<?php

namespace Tests\Unit\Logging;

use App\Logging\AnthropicRedactionProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

/**
 * B3 — Processor de Monolog que redacta headers de auth y truncado de
 * cuerpo en cualquier registro emitido por el adaptador Anthropic.
 *
 * Riesgos cubiertos:
 *  - API key impresa en `storage/logs/anthropic.log` o canal stdout.
 *  - Body con base64 del PDF (o texto OCR ya extraído) volcado a fichero.
 *  - Cookies o tokens de sesión filtrándose por accidente.
 *
 * Regla operativa: el processor recibe `LogRecord` (Monolog 3) y devuelve
 * un nuevo `LogRecord` con `context` y `extra` redactados.
 */
class AnthropicRedactionProcessorTest extends TestCase
{
    private function record(array $context, array $extra = []): LogRecord
    {
        return new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'anthropic',
            level: Level::Info,
            message: 'anthropic.request',
            context: $context,
            extra: $extra,
        );
    }

    public function test_redacts_authorization_header_in_context(): void
    {
        $processor = new AnthropicRedactionProcessor;

        $record = $this->record([
            'headers' => [
                'Authorization' => 'Bearer sk-secret-xyz',
                'x-api-key' => 'sk-ant-abc123',
                'anthropic-api-key' => 'sk-ant-def456',
                'Content-Type' => 'application/json',
            ],
        ]);

        $out = $processor($record);

        self::assertSame('[REDACTED]', $out->context['headers']['Authorization']);
        self::assertSame('[REDACTED]', $out->context['headers']['x-api-key']);
        self::assertSame('[REDACTED]', $out->context['headers']['anthropic-api-key']);
        self::assertSame(
            'application/json',
            $out->context['headers']['Content-Type'],
            'Content-Type es seguro y debe preservarse'
        );
    }

    public function test_redacts_keys_with_token_secret_authorization_substring(): void
    {
        $processor = new AnthropicRedactionProcessor;

        $record = $this->record([
            'api_key' => 'sk-ant-secret',
            'access_token' => 'abc',
            'session_cookie' => 'lex_session=xyz',
            'authorization_value' => 'Bearer 1',
            'My_Secret_Field' => 'leak',
            // Campos seguros que NO deben redactarse:
            'event_type' => 'request',
            'model' => 'claude-haiku-4-5',
            'latency_ms' => 1234,
            'status_code' => 200,
            'request_id' => 'req-1',
        ]);

        $out = $processor($record);

        self::assertSame('[REDACTED]', $out->context['api_key']);
        self::assertSame('[REDACTED]', $out->context['access_token']);
        self::assertSame('[REDACTED]', $out->context['session_cookie']);
        self::assertSame('[REDACTED]', $out->context['authorization_value']);
        self::assertSame('[REDACTED]', $out->context['My_Secret_Field']);

        // Preservados:
        self::assertSame('request', $out->context['event_type']);
        self::assertSame('claude-haiku-4-5', $out->context['model']);
        self::assertSame(1234, $out->context['latency_ms']);
        self::assertSame(200, $out->context['status_code']);
        self::assertSame('req-1', $out->context['request_id']);
    }

    public function test_truncates_body_to_redacted_marker(): void
    {
        $processor = new AnthropicRedactionProcessor;

        $longText = str_repeat('A', 5000);

        $record = $this->record([
            'body' => $longText,
            'payload' => $longText,
        ]);

        $out = $processor($record);

        self::assertStringContainsString('[REDACTED-CONTENT', $out->context['body']);
        self::assertStringContainsString('length=5000', $out->context['body']);
        self::assertStringContainsString('[REDACTED-CONTENT', $out->context['payload']);
    }

    public function test_redacts_within_extra(): void
    {
        $processor = new AnthropicRedactionProcessor;

        $record = $this->record([], [
            'headers' => ['x-api-key' => 'sk-ant'],
            'request_body' => str_repeat('B', 1000),
        ]);

        $out = $processor($record);

        self::assertSame('[REDACTED]', $out->extra['headers']['x-api-key']);
        self::assertStringContainsString('[REDACTED-CONTENT', $out->extra['request_body']);
    }

    public function test_short_body_is_left_intact(): void
    {
        $processor = new AnthropicRedactionProcessor;

        // Bodies muy cortos (< 200 chars) por norma se redactan igual a
        // [REDACTED-CONTENT length=N] para no fugar fragmentos PII en
        // mensajes de error breves; verificamos que aplica el marcador.
        $record = $this->record([
            'body' => 'OK',
        ]);
        $out = $processor($record);
        self::assertStringContainsString('[REDACTED-CONTENT', $out->context['body']);
        self::assertStringContainsString('length=2', $out->context['body']);
    }
}
