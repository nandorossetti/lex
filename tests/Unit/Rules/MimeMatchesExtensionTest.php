<?php

namespace Tests\Unit\Rules;

use App\Rules\MimeMatchesExtension;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Tests de App\Rules\MimeMatchesExtension: bloquea masquerades (mime real
 * que no casa con la extensión declarada), y deja pasar lo coherente y los
 * casos que delega a otras reglas (no-fichero, sin extensión, mime
 * desconocido).
 */
class MimeMatchesExtensionTest extends TestCase
{
    private function validate(mixed $value): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make(
            ['file' => $value],
            ['file' => [new MimeMatchesExtension]]
        );
    }

    public function test_pdf_with_pdf_extension_passes(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'demanda.pdf',
            "%PDF-1.4\nfake pdf content\n"
        );

        self::assertFalse($this->validate($file)->fails());
    }

    public function test_pdf_disguised_as_txt_is_rejected(): void
    {
        // Mime real = application/pdf, pero extensión declarada .txt.
        // UploadedFile::fake() devuelve siempre text/plain por la extensión,
        // así que escribimos un fichero REAL con la firma PDF para que
        // getMimeType() (finfo) detecte application/pdf de verdad.
        $tmp = tempnam(sys_get_temp_dir(), 'lex_mime_');
        file_put_contents(
            $tmp,
            "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF"
        );
        $file = new UploadedFile($tmp, 'malicioso.txt', 'text/plain', null, true);

        $validator = $this->validate($file);

        self::assertTrue($validator->fails(), 'PDF disfrazado de .txt debe rechazarse');
        self::assertMatchesRegularExpression(
            '/(MIME|extensión|coincide)/iu',
            $validator->errors()->first('file')
        );
    }

    public function test_non_uploaded_file_value_is_skipped(): void
    {
        // Un string cualquiera no es UploadedFile → la regla no opina.
        self::assertFalse($this->validate('no-soy-un-fichero')->fails());
    }

    public function test_file_without_extension_is_delegated_and_passes(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'sinextension',
            "%PDF-1.4\ncontenido\n"
        );

        self::assertFalse(
            $this->validate($file)->fails(),
            'Sin extensión declarada la regla delega y no rechaza'
        );
    }

    public function test_png_image_with_png_extension_passes(): void
    {
        $file = UploadedFile::fake()->image('foto.png', 10, 10);

        self::assertFalse($this->validate($file)->fails());
    }
}
