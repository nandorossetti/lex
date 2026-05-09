<?php

namespace App\Console\Commands;

use App\Services\Import\ImportProcessor;
use Illuminate\Console\Command;

/**
 * Genera la plantilla CSV para migración desde expedientes físicos.
 *
 * Uso:
 *   php artisan lex:export-import-template > plantilla.csv
 *
 * La plantilla contiene la cabecera oficial (CLAUDE.md sec. 9) más una fila
 * sintética de ejemplo (datos `Cliente Demo Uno`). Los datos NUNCA son reales.
 */
class ExportImportTemplate extends Command
{
    protected $signature = 'lex:export-import-template {--path= : Ruta destino (si vacío, escribe a stdout)}';

    protected $description = 'Exporta la plantilla CSV para importar expedientes físicos.';

    public function handle(): int
    {
        $headers = ImportProcessor::REQUIRED_HEADERS;
        $sampleRow = $this->sampleRow();

        $csv = implode(';', $headers)."\n".implode(';', $sampleRow)."\n";

        $path = (string) $this->option('path');
        if ($path !== '') {
            file_put_contents($path, $csv);
            $this->info("Plantilla escrita en {$path}");

            return self::SUCCESS;
        }

        $this->getOutput()->writeln($csv);

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function sampleRow(): array
    {
        // Datos sintéticos no reales. DNI con dígito de control válido pero
        // generado expresamente para demos (98765432M).
        return [
            'EXP-2018-0001',           // numero_antiguo
            '',                          // cliente (razón social cuando NO es persona física)
            'Demo Uno',                  // apellidos
            'Cliente',                   // nombre
            '98765432M',                 // dni_nif (DNI sintético)
            'Calle Falsa 123, 28001 Madrid', // direccion
            '+34 600 000 011',           // telefono
            'demo@example.com',          // email
            'Reclamación cantidad',      // asunto
            '01/02/2018',                // fecha_apertura
            '',                          // fecha_juicio
            '',                          // procurador
            '',                          // email_procurador
            '',                          // fax_procurador
            '',                          // numero_diligencias
            '',                          // juzgado
            '',                          // apud_acta
            '',                          // fecha_sentencia
            '',                          // recursos
            '',                          // procurador_contrario
            '',                          // email_procurador_contrario
            '',                          // fax_procurador_contrario
            '',                          // letrado_contrario
            '',                          // email_letrado_contrario
            '',                          // fax_letrado_contrario
            'Datos sintéticos de prueba', // observaciones
        ];
    }
}
