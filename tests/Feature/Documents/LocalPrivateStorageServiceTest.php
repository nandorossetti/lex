<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Services\Documents\LocalPrivateStorage;
use App\Services\Documents\NullDocumentAnalyzer;
use App\Services\Documents\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Cobertura de App\Services\Documents\LocalPrivateStorage y
 * NullDocumentAnalyzer:
 *  - store(): path canónico, checksum sha256, size, disco privado.
 *  - streamResponse(): headers attachment + no-store + tamaño.
 *  - delete(): borra el directorio del documento (todas las versiones).
 *  - NullDocumentAnalyzer: analyze()/analyzeBinary() devuelven resultado
 *    vacío sin tocar red.
 */
class LocalPrivateStorageServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local_private');
    }

    private function realUpload(string $name, string $content, string $mime): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lex_up_');
        file_put_contents($tmp, $content);

        return new UploadedFile($tmp, $name, $mime, null, true);
    }

    public function test_store_writes_to_canonical_path_with_checksum_and_size(): void
    {
        $case = LegalCase::factory()->create();
        $uuid = (string) Str::uuid();
        $content = "%PDF-1.4\ncontenido de prueba\n";
        $file = $this->realUpload('demanda.pdf', $content, 'application/pdf');

        $storage = new LocalPrivateStorage;
        $stored = $storage->store($file, $case, $uuid, 1);

        self::assertInstanceOf(StoredFile::class, $stored);
        self::assertSame('local_private', $stored->disk);
        self::assertStringContainsString('cases/', $stored->path);
        self::assertStringContainsString("/{$case->id}/documents/{$uuid}/v1.", $stored->path);
        self::assertSame(hash('sha256', $content), $stored->checksum);
        self::assertSame(strlen($content), $stored->size);

        Storage::disk('local_private')->assertExists($stored->path);
        self::assertSame($content, Storage::disk('local_private')->get($stored->path));
    }

    public function test_store_falls_back_to_bin_extension_for_unknown_mime(): void
    {
        $case = LegalCase::factory()->create();
        $uuid = (string) Str::uuid();
        // Sin extensión cliente y contenido binario arbitrario.
        $file = $this->realUpload('rawfile', "\x00\x01\x02rawbytes", 'application/octet-stream');

        $stored = (new LocalPrivateStorage)->store($file, $case, $uuid, 2);

        self::assertMatchesRegularExpression('/\/v2\.[a-z0-9]+$/', $stored->path);
    }

    public function test_stream_response_sets_attachment_and_no_store_headers(): void
    {
        $case = LegalCase::factory()->create(['number' => '2026-0007']);
        $document = Document::factory()->create([
            'case_id' => $case->id,
            'storage_disk' => 'local_private',
            'storage_path' => 'cases/2026/7/documents/abc/v1.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 21,
        ]);
        Storage::disk('local_private')->put($document->storage_path, 'fake-pdf-binary-21b');

        $response = (new LocalPrivateStorage)->streamResponse($document);

        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('2026-0007', $response->headers->get('Content-Disposition'));
        // Symfony reordena/normaliza las directivas de Cache-Control.
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringContainsString('must-revalidate', $cacheControl);
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        ob_start();
        $response->sendContent();
        $body = ob_get_clean();
        self::assertSame('fake-pdf-binary-21b', $body);
    }

    public function test_delete_removes_whole_document_directory(): void
    {
        $document = Document::factory()->create([
            'storage_disk' => 'local_private',
            'storage_path' => 'cases/2026/9/documents/uuid-x/v1.pdf',
        ]);
        Storage::disk('local_private')->put('cases/2026/9/documents/uuid-x/v1.pdf', 'v1');
        Storage::disk('local_private')->put('cases/2026/9/documents/uuid-x/v2.pdf', 'v2');

        (new LocalPrivateStorage)->delete($document);

        Storage::disk('local_private')->assertMissing('cases/2026/9/documents/uuid-x/v1.pdf');
        Storage::disk('local_private')->assertMissing('cases/2026/9/documents/uuid-x/v2.pdf');
    }

    public function test_delete_is_noop_when_path_is_empty(): void
    {
        $document = Document::factory()->create([
            'storage_disk' => 'local_private',
            'storage_path' => '',
        ]);

        // No debe lanzar excepción.
        (new LocalPrivateStorage)->delete($document);
        self::assertTrue(true);
    }

    public function test_null_analyzer_returns_empty_result_for_version(): void
    {
        $version = DocumentVersion::factory()->create();

        $result = (new NullDocumentAnalyzer)->analyze($version);

        self::assertSame('', $result->text);
        self::assertSame([], $result->metadata);
        self::assertNull($result->suggestedType);
        self::assertSame(0.0, $result->confidence);
    }

    public function test_null_analyzer_returns_empty_result_for_binary(): void
    {
        $result = (new NullDocumentAnalyzer)->analyzeBinary('%PDF-1.4 bytes', 'application/pdf');

        self::assertSame('', $result->text);
        self::assertSame([], $result->metadata);
        self::assertNull($result->suggestedType);
        self::assertSame(0.0, $result->confidence);
    }
}
