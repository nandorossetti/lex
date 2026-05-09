<?php

namespace App\Jobs;

use App\Models\Import;
use App\Services\Import\ImportProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Job que ejecuta la fase de validación del CSV. Idempotente: re-ejecutarlo
 * sobre la misma `Import` sobreescribe `import_rows` mediante updateOrCreate
 * en `ImportProcessor::validate()`.
 */
class ValidateImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $importId) {}

    public function handle(ImportProcessor $processor): void
    {
        $import = Import::query()->find($this->importId);
        if ($import === null) {
            return;
        }

        $processor->validate($import);
    }
}
