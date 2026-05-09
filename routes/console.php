<?php

use App\Jobs\DispatchDueRemindersJob;
use App\Jobs\PurgeOldAuditLogsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fase 6 — Recordatorios. Sin scheduler activo NO se disparan recordatorios.
// En producción asegurar `* * * * * php artisan schedule:run` en cron.
Schedule::job(new DispatchDueRemindersJob)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->name('reminders.dispatch_due');

// Fase 10 — Retención LOPDGDD/secreto profesional: purga audit_logs > 6 años.
// Diaria a las 03:00 (baja carga). Idempotente.
Schedule::job(new PurgeOldAuditLogsJob)
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->name('audit.purge_old');
