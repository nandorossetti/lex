<?php

namespace App\Services\Documents;

use App\Enums\DocumentTypeEnum;
use App\Models\DocumentVersion;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Adaptador Anthropic (Haiku 4.5 por defecto) para análisis documental.
 *
 *  - Lee el binario del disco asociado a la versión, lo codifica en base64
 *    y lo envía a la Messages API como bloque de tipo `document`.
 *  - El prompt pide JSON estricto en `data.content[0].text`. Si la respuesta
 *    no es 2xx el método lanza RuntimeException para que el job reintente.
 *  - El `suggested_type` se valida contra `DocumentTypeEnum::tryFrom()` para
 *    no aceptar valores inventados por la IA.
 */
class ClaudeDocumentAnalyzer implements DocumentAnalysisServiceInterface
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    private const ANTHROPIC_VERSION = '2023-06-01';

    private const SYSTEM_PROMPT = <<<'PROMPT'
Eres un asistente jurídico que analiza documentos legales en español.
Devuelve SIEMPRE un JSON válido con esta forma exacta:
{
  "text": "<texto extraído del documento>",
  "suggested_type": "<uno de: identificacion_cliente, hoja_encargo, documentacion_inicial, demanda, contestacion, escrito, prueba, resolucion, sentencia, recurso, comunicacion, factura, justificante_pago, apud_acta, otro>",
  "metadata": { "fechas": [...], "importes": [...], "partes": [...] }
}
No incluyas texto fuera del JSON.
PROMPT;

    public function analyze(DocumentVersion $version): DocumentAnalysisResult
    {
        $config = config('services.anthropic');
        $apiKey = $config['api_key'] ?? null;
        $model = $config['model'] ?? 'claude-haiku-4-5';
        $timeout = (int) ($config['timeout'] ?? 60);

        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('Anthropic API key no configurada.');
        }

        $disk = Storage::disk($version->storage_disk);
        $binary = $disk->get($version->storage_path);
        if ($binary === null) {
            throw new RuntimeException('No se pudo leer el binario para análisis.');
        }

        $payload = [
            'model' => $model,
            'max_tokens' => 4096,
            'system' => self::SYSTEM_PROMPT,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'document',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => $version->mime_type,
                            'data' => base64_encode($binary),
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => 'Analiza el documento y responde SOLO con el JSON solicitado.',
                    ],
                ],
            ]],
        ];

        $startedAt = microtime(true);
        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => self::ANTHROPIC_VERSION,
            'content-type' => 'application/json',
        ])
            ->timeout($timeout)
            ->post(self::ENDPOINT, $payload);

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $response->successful()) {
            // B3 — log al canal `anthropic` (redactado por processor).
            // El processor sustituye headers Authorization/x-api-key y
            // marca body/payload como [REDACTED-CONTENT length=N].
            Log::channel('anthropic')->warning('anthropic.response_error', [
                'event_type' => 'response_error',
                'model' => $model,
                'status_code' => $response->status(),
                'latency_ms' => $latencyMs,
                'document_version_id' => $version->id,
            ]);

            throw new RuntimeException(
                sprintf('Anthropic devolvió HTTP %d', $response->status())
            );
        }

        Log::channel('anthropic')->info('anthropic.response_ok', [
            'event_type' => 'response_ok',
            'model' => $model,
            'status_code' => $response->status(),
            'latency_ms' => $latencyMs,
            'document_version_id' => $version->id,
        ]);

        $data = $response->json();

        // Esperamos data.content[0].text (string JSON serializado).
        $rawText = $data['content'][0]['text'] ?? null;
        if (! is_string($rawText) || $rawText === '') {
            throw new RuntimeException('Anthropic devolvió respuesta sin contenido textual.');
        }

        $parsed = json_decode($rawText, true);
        if (! is_array($parsed)) {
            // Algunos modelos pueden envolver el JSON en ```json ... ```. Hacemos
            // un intento de saneo eliminando vallas de código.
            $stripped = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $rawText) ?? $rawText;
            $parsed = json_decode(trim($stripped), true);
        }

        if (! is_array($parsed)) {
            throw new RuntimeException('Anthropic devolvió un payload no parseable como JSON.');
        }

        $text = (string) ($parsed['text'] ?? '');
        $rawSuggested = $parsed['suggested_type'] ?? null;
        $suggestedType = is_string($rawSuggested)
            ? (DocumentTypeEnum::tryFrom($rawSuggested)?->value)
            : null;

        $metadata = is_array($parsed['metadata'] ?? null) ? $parsed['metadata'] : [];
        if ($suggestedType !== null) {
            $metadata['suggested_type'] = $suggestedType;
        }

        $confidence = isset($parsed['confidence']) && is_numeric($parsed['confidence'])
            ? (float) $parsed['confidence']
            : 0.85;

        return new DocumentAnalysisResult(
            text: $text,
            metadata: $metadata,
            suggestedType: $suggestedType,
            confidence: max(0.0, min(1.0, $confidence)),
        );
    }
}
