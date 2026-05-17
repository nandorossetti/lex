<?php

namespace App\Services\Documents;

use App\Enums\DocumentStatus;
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
  "text": "<texto extraído del documento, transcripción literal>",
  "title": "<TÍTULO HUMANO de un documento jurídico. Máximo 80 caracteres en español. Debe describir QUÉ es el documento y de QUÉ trata, en lenguaje natural redactado para un abogado.

  Reglas estrictas:
  - PROHIBIDO copiar el nombre del fichero, códigos LexNET, IDs internos, números de expediente largos, fechas en formato YYYYMMDDHHMMSS ni cadenas tipo '2026_0000158_DIP_20261087...'.
  - PROHIBIDO empezar con 'Documento de', 'Archivo', 'Fichero'.
  - PROHIBIDO usar comillas dentro del título.
  - PROHIBIDO usar guiones bajos.
  - Capitaliza solo la primera palabra y nombres propios (juzgados, ciudades, personas).
  - Si el documento es un oficio, traslado, diligencia, sentencia, etc., DILO en el título.
  - Incluye el número de autos o referencia solo si es corto (p.ej. '145/2026').

  Buenos ejemplos:
    'Oficio del Juzgado Mercantil 1 Madrid — gestiones requeridas autos 145/2026'
    'Diligencia de ordenación procedimiento ordinario 145/2026'
    'Factura ANTH-2026-0009 servicios API Anthropic'
    'Sentencia desestimatoria recurso reposición 87/2025'
    'Hoja de encargo custodia menores cliente Pérez'

  Malos ejemplos (NO HAGAS ESTO):
    '2026_0000158_DIP_20261087322045620260422120621_002_REMITIENDO OFICIO DC GESTIONES REQUERIDAS'
    'Documento de Oficio'
    'PDF 145_2026.pdf'
  >",
  "summary": "<resumen ejecutivo de 2 a 4 frases en español. Explica qué es el documento, qué partes intervienen, qué se decide o se pide y cualquier dato económico o procesal relevante. Lenguaje claro, sin tecnicismos innecesarios, en tono profesional. NO repitas la transcripción literal.>",
  "suggested_type": "<uno de: identificacion_cliente, hoja_encargo, documentacion_inicial, demanda, contestacion, escrito, prueba, resolucion, sentencia, recurso, comunicacion, factura, justificante_pago, apud_acta, otro>",
  "suggested_status": "<uno de: borrador, final, firmado, presentado, recibido, archivado. Reglas: 'firmado' si lleva firma electrónica/manuscrita o sello; 'presentado' si tiene sello de presentación o cargo del juzgado; 'recibido' si proviene de un tercero (notificación, oficio entrante, email externo, factura recibida); 'final' si es un documento cerrado del propio despacho sin firma todavía; 'archivado' si el contenido lo declara; 'borrador' solo si hay marcas explícitas de borrador o draft.>",
  "document_date": "<FECHA PRINCIPAL del documento en formato ISO YYYY-MM-DD. Es la fecha que un abogado entendería como 'cuándo se hizo este documento': fecha de emisión de la factura, fecha de firma del contrato, fecha de la resolución/sentencia, fecha de notificación, fecha del escrito. NUNCA uses fechas mencionadas como referencia histórica (citas a leyes, normas o jurisprudencia tipo 'Ley de 21 de marzo de 1998'), ni fechas de hechos relatados dentro del documento. Si el documento tiene varias fechas de emisión, usa la más reciente. Si no puedes identificar una fecha clara del documento mismo, devuelve null.>",
  "metadata": { "fechas": [...], "importes": [...], "partes": [...] }
}
No incluyas texto fuera del JSON.
PROMPT;

    public function analyze(DocumentVersion $version): DocumentAnalysisResult
    {
        $disk = Storage::disk($version->storage_disk);
        $binary = $disk->get($version->storage_path);
        if ($binary === null) {
            throw new RuntimeException('No se pudo leer el binario para análisis.');
        }

        return $this->analyzeBinary($binary, (string) $version->mime_type, $version->id);
    }

    public function analyzeBinary(string $binary, string $mimeType, ?int $versionIdForLog = null): DocumentAnalysisResult
    {
        $config = config('services.anthropic');
        $apiKey = $config['api_key'] ?? null;
        $model = $config['model'] ?? 'claude-haiku-4-5-20251001';
        $timeout = (int) ($config['timeout'] ?? 60);

        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('Anthropic API key no configurada.');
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
                            'media_type' => $mimeType,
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
            // El body de error de Anthropic NO contiene contenido del
            // documento — solo el motivo (model not found, invalid
            // params, etc.). Lo incluimos en el log para diagnóstico;
            // el processor del canal sigue redactando headers y
            // cualquier campo `body/payload`/`data` por si acaso.
            $errorBody = $response->json('error') ?? [];

            Log::channel('anthropic')->warning('anthropic.response_error', [
                'event_type' => 'response_error',
                'model' => $model,
                'status_code' => $response->status(),
                'latency_ms' => $latencyMs,
                'document_version_id' => $versionIdForLog,
                'anthropic_error_type' => $errorBody['type'] ?? null,
                'anthropic_error_message' => is_string($errorBody['message'] ?? null)
                    ? mb_substr($errorBody['message'], 0, 240)
                    : null,
            ]);

            throw new RuntimeException(
                sprintf(
                    'Anthropic devolvió HTTP %d (%s)',
                    $response->status(),
                    $errorBody['message'] ?? 'sin detalle',
                )
            );
        }

        Log::channel('anthropic')->info('anthropic.response_ok', [
            'event_type' => 'response_ok',
            'model' => $model,
            'status_code' => $response->status(),
            'latency_ms' => $latencyMs,
            'document_version_id' => $versionIdForLog,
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

        // Resumen humano del documento — recortado a 2 000 chars para
        // proteger la tabla `documents.metadata` de payloads enormes.
        if (is_string($parsed['summary'] ?? null) && $parsed['summary'] !== '') {
            $metadata['summary'] = mb_substr($parsed['summary'], 0, 2000);
        }

        // Título descriptivo redactado por la IA. Lo persistimos en
        // metadata; el AnalyzeUploadController lo expone al frontend
        // como `title` sugerido para la subida.
        if (is_string($parsed['title'] ?? null) && $parsed['title'] !== '') {
            $metadata['title'] = mb_substr(trim((string) $parsed['title']), 0, 120);
        }

        // Estado sugerido del documento (borrador/final/firmado/…).
        // Validado contra `DocumentStatus::tryFrom()` para descartar
        // valores inventados por la IA.
        if (is_string($parsed['suggested_status'] ?? null)) {
            $statusValue = DocumentStatus::tryFrom($parsed['suggested_status'])?->value;
            if ($statusValue !== null) {
                $metadata['suggested_status'] = $statusValue;
            }
        }

        // Fecha principal del documento (no la primera del array
        // `fechas`, que puede ser una cita histórica). La IA la elige
        // específicamente cuando puede; aquí solo validamos formato.
        if (is_string($parsed['document_date'] ?? null) && $parsed['document_date'] !== '') {
            $metadata['document_date'] = mb_substr((string) $parsed['document_date'], 0, 32);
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
