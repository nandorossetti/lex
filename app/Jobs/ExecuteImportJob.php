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
 * Job que materializa los Clients/Cases a partir de las filas válidas.
 *
 * Idempotencia: el processor solo procesa filas con `status='valid'` y
 * `created_entity_id IS NULL`, con `firstOrCreate` para clientes. Re-ejecutar
 * el job no duplica entidades.
 */
class ExecuteImportJob implements ShouldQueue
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

        $processor->execute($import);
    }
}
