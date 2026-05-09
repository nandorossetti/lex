<?php

namespace App\Jobs;

use App\Models\AuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Purga audit_logs anteriores a la retención mínima legal (LOPDGDD/secreto
 * profesional: 6 años por defecto, configurable en `config/lex.audit.retention_years`).
 *
 * Diseño:
 *  - Borrado físico (no soft) — `audit_logs` no usa SoftDeletes y los logs
 *    históricos > retención no son útiles ni legalmente exigibles.
 *  - Lote de 5000 filas por iteración para no bloquear la BD.
 *  - Idempotente: si no hay nada que borrar, sale silenciosamente.
 *
 * Programado en `routes/console.php` con `daily()`.
 */
class PurgeOldAuditLogsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function handle(): void
    {
        $years = (int) config('lex.audit.retention_years', 6);
        $threshold = now()->subYears($years);

        $totalDeleted = 0;
        do {
            $deleted = AuditLog::query()
                ->where('created_at', '<', $threshold)
                ->limit(5000)
                ->delete();
            $totalDeleted += $deleted;
        } while ($deleted > 0);

        if ($totalDeleted > 0) {
            Log::info('PurgeOldAuditLogsJob.purged', [
                'rows' => $totalDeleted,
                'threshold' => $threshold->toIso8601String(),
                'retention_years' => $years,
            ]);
        }
    }
}
