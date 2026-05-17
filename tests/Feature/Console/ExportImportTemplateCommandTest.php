<?php

namespace Tests\Feature\Console;

use App\Services\Import\ImportProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `lex:export-import-template` exporta la plantilla CSV oficial de migración.
 *
 * - Sin --path escribe a stdout con la cabecera REQUIRED_HEADERS.
 * - Con --path escribe el fichero y confirma la ruta.
 * - Los datos de ejemplo son SINTÉTICOS (no PII real).
 */
class ExportImportTemplateCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_outputs_template_to_stdout(): void
    {
        $this->artisan('lex:export-import-template')
            ->expectsOutputToContain(implode(';', ImportProcessor::REQUIRED_HEADERS))
            ->assertExitCode(0);
    }

    public function test_writes_template_to_path(): void
    {
        $path = sys_get_temp_dir().'/lex_tpl_'.uniqid().'.csv';

        try {
            $this->artisan('lex:export-import-template', ['--path' => $path])
                ->expectsOutputToContain("Plantilla escrita en {$path}")
                ->assertExitCode(0);

            $this->assertFileExists($path);
            $content = (string) file_get_contents($path);

            $header = implode(';', ImportProcessor::REQUIRED_HEADERS);
            $this->assertStringContainsString($header, $content);
            // Fila sintética: no PII real.
            $this->assertStringContainsString('demo@example.com', $content);
            $this->assertStringContainsString('Datos sintéticos de prueba', $content);

            // La cabecera y al menos una fila de datos.
            $lines = array_values(array_filter(explode("\n", trim($content))));
            $this->assertGreaterThanOrEqual(2, count($lines));
            $this->assertSame(
                count(ImportProcessor::REQUIRED_HEADERS),
                count(explode(';', $lines[0])),
            );
        } finally {
            @unlink($path);
        }
    }
}
