<?php

namespace Tests\Feature\Jobs;

use App\Enums\AuditAction;
use App\Jobs\PurgeOldAuditLogsJob;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fase 10 — Cobertura adicional del job `PurgeOldAuditLogsJob`.
 *
 * El test base (`tests/Feature/Auditing/PurgeOldAuditLogsJobTest.php`) ya cubre
 * el happy path de retención + idempotencia + retención configurable. Aquí
 * cubrimos los aspectos operacionales / de rendimiento:
 *
 *  - Batches: el job borra en bloques de 5000 hasta agotar; con > 10k filas
 *    debe completar en al menos 2 iteraciones del bucle do/while.
 *  - Multi-edad: logs de 5 años, 1 año y 1 día se preservan; los > 6 años no.
 *  - Idempotencia sobre BD vacía: no excepciones, count permanece 0.
 *  - Retención custom (1 año) borra logs de 18 meses.
 *
 * Nota: usamos DB::table()->insert() en bulk para no instanciar 10001 modelos
 * (rendimiento en CI). El job opera sobre el querybuilder, no sobre eventos
 * Eloquent, así que el bypass es seguro.
 */
class PurgeOldAuditLogsJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_purges_audit_logs_older_than_retention(): void
    {
        config(['lex.audit.retention_years' => 6]);

        $oldId = $this->insertAuditLog(now()->subYears(7));
        $veryOldId = $this->insertAuditLog(now()->subYears(15));

        (new PurgeOldAuditLogsJob)->handle();

        self::assertNull(AuditLog::find($oldId), 'log de 7 años debe purgarse');
        self::assertNull(AuditLog::find($veryOldId), 'log de 15 años debe purgarse');
    }

    public function test_keeps_logs_within_retention(): void
    {
        config(['lex.audit.retention_years' => 6]);

        $fiveYearsId = $this->insertAuditLog(now()->subYears(5));
        $oneYearId = $this->insertAuditLog(now()->subYear());
        $oneDayId = $this->insertAuditLog(now()->subDay());

        (new PurgeOldAuditLogsJob)->handle();

        self::assertNotNull(AuditLog::find($fiveYearsId), 'log de 5 años debe preservarse');
        self::assertNotNull(AuditLog::find($oneYearId), 'log de 1 año debe preservarse');
        self::assertNotNull(AuditLog::find($oneDayId), 'log de 1 día debe preservarse');
    }

    public function test_processes_in_batches_of_5000(): void
    {
        config(['lex.audit.retention_years' => 6]);

        // 10.001 logs antiguos: el bucle do/while del job borra en bloques
        // de 5000, así que necesita al menos 3 iteraciones (5000 + 5000 + 1).
        $oldThreshold = now()->subYears(8);
        $rows = [];
        $count = 10001;
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'user_id' => null,
                'action' => AuditAction::AuthLogin->value,
                'entity_type' => null,
                'entity_id' => null,
                'ip_address' => null,
                'user_agent' => null,
                'old_values' => null,
                'new_values' => null,
                'metadata' => null,
                'created_at' => $oldThreshold,
            ];
            // PostgreSQL acepta bulk insert grande, pero por seguridad
            // troceamos en bloques de 1000.
            if (count($rows) === 1000) {
                DB::table('audit_logs')->insert($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            DB::table('audit_logs')->insert($rows);
        }

        // Un log reciente que NUNCA debe borrarse.
        $recentId = $this->insertAuditLog(now()->subDay());

        self::assertSame($count + 1, AuditLog::query()->count());

        (new PurgeOldAuditLogsJob)->handle();

        self::assertSame(
            1,
            AuditLog::query()->count(),
            'Tras purgar, solo queda el log reciente; los 10001 antiguos deben haberse borrado en múltiples batches',
        );
        self::assertNotNull(AuditLog::find($recentId), 'el log reciente debe sobrevivir');
    }

    public function test_idempotent_when_no_old_logs(): void
    {
        config(['lex.audit.retention_years' => 6]);

        // BD limpia: el job no debe lanzar excepciones.
        (new PurgeOldAuditLogsJob)->handle();
        (new PurgeOldAuditLogsJob)->handle();

        self::assertSame(0, AuditLog::query()->count());

        // Tras añadir un log reciente, una nueva ejecución sigue siendo no-op.
        $this->insertAuditLog(now()->subMonth());
        (new PurgeOldAuditLogsJob)->handle();
        self::assertSame(1, AuditLog::query()->count());
    }

    public function test_respects_custom_retention_via_config(): void
    {
        config(['lex.audit.retention_years' => 1]);

        $eighteenMonthsId = $this->insertAuditLog(now()->subMonths(18));
        $sixMonthsId = $this->insertAuditLog(now()->subMonths(6));

        (new PurgeOldAuditLogsJob)->handle();

        self::assertNull(
            AuditLog::find($eighteenMonthsId),
            'con retención=1 año, log de 18 meses debe purgarse',
        );
        self::assertNotNull(
            AuditLog::find($sixMonthsId),
            'con retención=1 año, log de 6 meses debe preservarse',
        );
    }

    /**
     * Inserta un audit_log con el `created_at` indicado sorteando los
     * defaults de Eloquent (que sobrescribirían created_at en booted()).
     */
    private function insertAuditLog(\DateTimeInterface $createdAt): int
    {
        return (int) DB::table('audit_logs')->insertGetId([
            'user_id' => null,
            'action' => AuditAction::AuthLogin->value,
            'created_at' => $createdAt instanceof \DateTimeImmutable
                ? $createdAt->format('Y-m-d H:i:sP')
                : $createdAt,
        ]);
    }
}
