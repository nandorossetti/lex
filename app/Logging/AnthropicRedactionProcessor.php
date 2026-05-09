<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * B3 — Processor Monolog que redacta información sensible en cualquier
 * registro emitido por el adaptador Anthropic.
 *
 * Aplica DOS reglas:
 *
 *  1. Cualquier clave (de primer o segundo nivel, recursivo) cuyo nombre
 *     contenga `api_key`, `secret`, `token`, `cookie` o `authorization`
 *     (case-insensitive) se sustituye por el literal `[REDACTED]`.
 *     También se cubren los headers HTTP típicos: `Authorization`,
 *     `x-api-key` y `anthropic-api-key`.
 *
 *  2. Las claves `body`, `payload`, `request_body`, `response_body`,
 *     `data`, `content` se sustituyen por
 *     `[REDACTED-CONTENT length=N]` independientemente de su tamaño.
 *     Esto evita filtrar el binario base64 del PDF, el texto OCR ya
 *     extraído o cualquier fragmento literal que la IA devuelva.
 *
 * Las claves seguras que SIEMPRE se preservan (no caen en regla 1 ni 2):
 *  - `event_type`, `model`, `latency_ms`, `status_code`, `request_id`,
 *    `document_id`, `document_version_id`, `dropped_keys`,
 *    `Content-Type`, `anthropic-version`, `attempt`, `error_class`.
 *
 * Diseñado para canal `anthropic` definido en `config/logging.php`. El
 * canal es el único punto donde el adaptador Claude debe escribir
 * (el job AnalyzeDocumentJob también usa este canal cuando descarta
 * claves de metadata IA por whitelist).
 */
class AnthropicRedactionProcessor implements ProcessorInterface
{
    private const SENSITIVE_NAME_PATTERNS = [
        'api_key',
        'api-key', // x-api-key, anthropic-api-key
        'apikey',
        'secret',
        'token',
        'cookie',
        'authorization',
    ];

    /**
     * Headers HTTP cuyo VALOR siempre se redacta (independientemente de
     * que el nombre case con SENSITIVE_NAME_PATTERNS). Comparación
     * case-insensitive contra el nombre exacto del header.
     */
    private const REDACT_HEADER_NAMES = [
        'authorization',
        'x-api-key',
        'anthropic-api-key',
        'cookie',
        'set-cookie',
    ];

    /**
     * Claves cuyo VALOR siempre se sustituye por `[REDACTED-CONTENT
     * length=N]`. Cubre cuerpos de petición/respuesta y bloques de
     * contenido textual.
     */
    private const CONTENT_KEYS = [
        'body',
        'payload',
        'request_body',
        'response_body',
        'data',
        'content',
        'text',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
        );
    }

    /**
     * @param  array<string,mixed>  $values
     * @return array<string,mixed>
     */
    private function redactArray(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = $this->redactPair((string) $key, $value);
        }

        return $values;
    }

    private function redactPair(string $key, mixed $value): mixed
    {
        $lower = strtolower($key);

        // 1. Nombre de la clave sospechoso → redact directo.
        if ($this->keyIsSensitive($lower)) {
            return '[REDACTED]';
        }

        // 2. Headers: redactar el valor de los conocidos.
        if ($lower === 'headers' && is_array($value)) {
            return $this->redactHeaders($value);
        }

        // 3. Claves de contenido → marcador con length.
        if (in_array($lower, self::CONTENT_KEYS, true)) {
            return $this->contentMarker($value);
        }

        // 4. Recursión sobre arrays anidados.
        if (is_array($value)) {
            return $this->redactArray($value);
        }

        return $value;
    }

    private function keyIsSensitive(string $lowerKey): bool
    {
        foreach (self::SENSITIVE_NAME_PATTERNS as $pattern) {
            if (str_contains($lowerKey, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string,mixed>  $headers
     * @return array<string,mixed>
     */
    private function redactHeaders(array $headers): array
    {
        foreach ($headers as $name => $value) {
            $lowerName = strtolower((string) $name);
            if (
                in_array($lowerName, self::REDACT_HEADER_NAMES, true)
                || $this->keyIsSensitive($lowerName)
            ) {
                $headers[$name] = '[REDACTED]';
            }
        }

        return $headers;
    }

    private function contentMarker(mixed $value): string
    {
        if (is_string($value)) {
            $length = strlen($value);
        } elseif (is_array($value)) {
            $length = strlen((string) json_encode($value));
        } else {
            $length = strlen((string) $value);
        }

        return sprintf('[REDACTED-CONTENT length=%d]', $length);
    }
}
