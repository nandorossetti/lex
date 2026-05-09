<?php

use App\Http\Controllers\Calendar;
use App\Http\Controllers\CaseParties;
use App\Http\Controllers\Cases;
use App\Http\Controllers\Clients\AutocompleteController as ClientsAutocompleteController;
use App\Http\Controllers\Clients\ClientsController;
use App\Http\Controllers\Clients\DuplicateCheckController;
use App\Http\Controllers\Communications;
use App\Http\Controllers\Courts;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Documents;
use App\Http\Controllers\DocumentVersions;
use App\Http\Controllers\Events;
use App\Http\Controllers\Finance;
use App\Http\Controllers\Imports;
use App\Http\Controllers\Notifications;
use App\Http\Controllers\Proceedings;
use App\Http\Controllers\Reports;
use App\Http\Controllers\Search;
use App\Http\Controllers\Tasks;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Fase 2 — Clientes (detección de duplicados + CRUD).
    Route::get('clientes', [ClientsController::class, 'index'])
        ->middleware('can:clients.viewAny')
        ->name('clients.index');
    Route::get('clientes/crear', [ClientsController::class, 'create'])
        ->middleware('can:clients.create')
        ->name('clients.create');
    Route::post('clientes', [ClientsController::class, 'store'])
        ->middleware('can:clients.create')
        ->name('clients.store');
    Route::post('clientes/comprobar-duplicado', DuplicateCheckController::class)
        ->middleware(['can:clients.create', 'throttle:30,1'])
        ->name('clients.duplicate-check');
    // OJO: declarar antes que el placeholder dinámico /clientes/{client}
    // para que `clientes/buscar` no se interprete como id.
    Route::get('clientes/buscar', ClientsAutocompleteController::class)
        ->middleware(['can:clients.viewAny', 'throttle:60,1'])
        ->name('clients.autocomplete');
    Route::get('clientes/{client}', [ClientsController::class, 'show'])
        ->middleware('can:clients.view')
        ->whereNumber('client')
        ->name('clients.show');
    Route::get('clientes/{client}/editar', [ClientsController::class, 'edit'])
        ->middleware('can:clients.update')
        ->whereNumber('client')
        ->name('clients.edit');
    Route::put('clientes/{client}', [ClientsController::class, 'update'])
        ->middleware('can:clients.update')
        ->whereNumber('client')
        ->name('clients.update');
    Route::delete('clientes/{client}', [ClientsController::class, 'destroy'])
        ->middleware('can:clients.delete')
        ->whereNumber('client')
        ->name('clients.destroy');

    // -----------------------------------------------------------------
    // Fase 3 — Expedientes, partes, procedimientos y juzgados.
    // Las policies se aplican vía Gate::authorize dentro de cada
    // controlador (las restricciones contextuales no caben en
    // middleware can: porque dependen del modelo concreto).
    // -----------------------------------------------------------------
    Route::get('expedientes', Cases\IndexController::class)
        ->middleware('can:cases.viewAny')
        ->name('cases.index');
    Route::get('expedientes/crear', Cases\CreateController::class)
        ->middleware('can:cases.create')
        ->name('cases.create');
    Route::post('expedientes', Cases\StoreController::class)
        ->middleware('can:cases.create')
        ->name('cases.store');
    Route::get('expedientes/{case}', Cases\ShowController::class)
        ->whereNumber('case')
        ->name('cases.show');
    Route::get('expedientes/{case}/editar', Cases\EditController::class)
        ->whereNumber('case')
        ->name('cases.edit');
    Route::put('expedientes/{case}', Cases\UpdateController::class)
        ->whereNumber('case')
        ->name('cases.update');
    Route::post('expedientes/{case}/archivar', Cases\ArchiveController::class)
        ->whereNumber('case')
        ->name('cases.archive');

    // Desbloqueo de expedientes "especialmente protegidos" — pantalla de
    // contraseña que precede a `cases.show`. Throttle defensivo contra
    // intentos por fuerza bruta (10/min por IP+user).
    Route::get('expedientes/{case}/desbloquear', [Cases\UnlockController::class, 'show'])
        ->whereNumber('case')
        ->name('cases.unlock.show');
    Route::post('expedientes/{case}/desbloquear', [Cases\UnlockController::class, 'unlock'])
        ->whereNumber('case')
        ->middleware('throttle:10,1')
        ->name('cases.unlock');
    Route::post('expedientes/{case}/resetear-contrasena', Cases\ResetAccessPasswordController::class)
        ->whereNumber('case')
        ->middleware('throttle:5,1')
        ->name('cases.access-password.reset');

    // Partes del expediente
    Route::post('expedientes/{case}/partes', CaseParties\StoreController::class)
        ->whereNumber('case')
        ->name('case-parties.store');
    Route::put('expedientes/{case}/partes/{party}', CaseParties\UpdateController::class)
        ->whereNumber(['case', 'party'])
        ->name('case-parties.update');
    Route::delete('expedientes/{case}/partes/{party}', CaseParties\DestroyController::class)
        ->whereNumber(['case', 'party'])
        ->name('case-parties.destroy');

    // Procedimientos
    Route::post('expedientes/{case}/procedimientos', Proceedings\StoreController::class)
        ->whereNumber('case')
        ->name('proceedings.store');
    Route::put('procedimientos/{proceeding}', Proceedings\UpdateController::class)
        ->whereNumber('proceeding')
        ->name('proceedings.update');

    // Juzgados — catálogo
    Route::get('juzgados/buscar', Courts\AutocompleteController::class)
        ->middleware('throttle:60,1')
        ->name('courts.autocomplete');
    Route::get('juzgados', Courts\IndexController::class)
        ->name('courts.index');
    Route::post('juzgados', Courts\StoreController::class)
        ->name('courts.store');
    Route::put('juzgados/{court}', Courts\UpdateController::class)
        ->whereNumber('court')
        ->name('courts.update');
    // -----------------------------------------------------------------
    // Fase 4 — Documentos (storage privado, versionado, OCR / IA Claude).
    // Throttling: defensa frente a exfiltración masiva por usuario válido y
    // audit floods (importante security audit #1).
    // -----------------------------------------------------------------
    Route::post('expedientes/{case}/documentos', Documents\StoreController::class)
        ->whereNumber('case')
        ->middleware('throttle:20,1')
        ->name('documents.store');
    Route::get('documentos/{document}', Documents\ShowController::class)
        ->whereNumber('document')
        ->middleware('throttle:60,1')
        ->name('documents.show');
    Route::get('documentos/{document}/descargar', Documents\DownloadController::class)
        ->whereNumber('document')
        ->middleware('throttle:30,1')
        ->name('documents.download');
    Route::get('documentos/{document}/preview', Documents\PreviewController::class)
        ->whereNumber('document')
        ->middleware('throttle:60,1')
        ->name('documents.preview');
    Route::delete('documentos/{document}', Documents\DestroyController::class)
        ->whereNumber('document')
        ->middleware('throttle:10,1')
        ->name('documents.destroy');
    Route::post('documentos/{document}/versiones', DocumentVersions\StoreController::class)
        ->whereNumber('document')
        ->middleware('throttle:20,1')
        ->name('document-versions.store');

    // -----------------------------------------------------------------
    // Fase 5 — Comunicaciones (timeline del expediente).
    // Throttling defensivo: alta volumen normal pero limitado para
    // contener floods de auditoría desde un usuario válido comprometido.
    // -----------------------------------------------------------------
    Route::post('expedientes/{case}/comunicaciones', Communications\StoreController::class)
        ->whereNumber('case')
        ->middleware('throttle:60,1')
        ->name('communications.store');
    Route::put('comunicaciones/{communication}', Communications\UpdateController::class)
        ->whereNumber('communication')
        ->middleware('throttle:30,1')
        ->name('communications.update');
    Route::delete('comunicaciones/{communication}', Communications\DestroyController::class)
        ->whereNumber('communication')
        ->middleware('throttle:10,1')
        ->name('communications.destroy');

    // -----------------------------------------------------------------
    // Fase 6 — Agenda, eventos, tareas y recordatorios.
    // -----------------------------------------------------------------
    Route::get('agenda', Calendar\IndexController::class)
        ->middleware('can:events.view')
        ->name('calendar.index');
    Route::post('eventos', Events\StoreController::class)
        ->middleware(['can:events.create', 'throttle:30,1'])
        ->name('events.store');
    Route::put('eventos/{event}', Events\UpdateController::class)
        ->whereNumber('event')
        ->middleware('throttle:30,1')
        ->name('events.update');
    Route::delete('eventos/{event}', Events\DestroyController::class)
        ->whereNumber('event')
        ->middleware('throttle:10,1')
        ->name('events.destroy');

    Route::get('tareas', Tasks\IndexController::class)
        ->middleware('can:tasks.view')
        ->name('tasks.index');
    Route::post('tareas', Tasks\StoreController::class)
        ->middleware(['can:tasks.create', 'throttle:30,1'])
        ->name('tasks.store');
    Route::put('tareas/{task}', Tasks\UpdateController::class)
        ->whereNumber('task')
        ->middleware('throttle:30,1')
        ->name('tasks.update');
    Route::post('tareas/{task}/completar', Tasks\CompleteController::class)
        ->whereNumber('task')
        ->middleware('throttle:30,1')
        ->name('tasks.complete');
    // No se aplica `can:tasks.assign` como middleware: la matriz contextual
    // permite al abogado responsable reasignar dentro de su caso aunque su
    // rol no tenga `tasks.assign`. La autorización fina la hace TaskPolicy::reassign.
    Route::post('tareas/{task}/reasignar', Tasks\ReassignController::class)
        ->whereNumber('task')
        ->middleware('throttle:10,1')
        ->name('tasks.reassign');

    // Notificaciones (campana del topbar y bandeja completa).
    Route::get('notificaciones', Notifications\IndexController::class)
        ->name('notifications.index');
    Route::post('notificaciones/{notification}/leer', Notifications\MarkReadController::class)
        ->whereUuid('notification')
        ->name('notifications.markRead');

    // -----------------------------------------------------------------
    // Fase 7 — Finanzas: provisiones, pagos, gastos, facturas, dashboard.
    // Reglas (CLAUDE.md sec. 10):
    //   - finance.update bloquea colaborador_externo y solo_lectura.
    //   - finance.issueInvoice/cancelInvoice limitan emisión y anulación a
    //     contabilidad/dirección (cancelar es admin/dirección).
    //   - Throttling defensivo en mutaciones para contener floods.
    // -----------------------------------------------------------------
    Route::post('expedientes/{case}/provisiones', Finance\Provisions\StoreController::class)
        ->whereNumber('case')
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('provisions.store');
    Route::put('provisiones/{provision}', Finance\Provisions\UpdateController::class)
        ->whereNumber('provision')
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('provisions.update');
    Route::delete('provisiones/{provision}', Finance\Provisions\DestroyController::class)
        ->whereNumber('provision')
        ->middleware(['can:finance.update', 'throttle:10,1'])
        ->name('provisions.destroy');

    Route::post('expedientes/{case}/pagos', Finance\Payments\StoreController::class)
        ->whereNumber('case')
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('payments.store');
    Route::put('pagos/{payment}', Finance\Payments\UpdateController::class)
        ->whereNumber('payment')
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('payments.update');
    Route::delete('pagos/{payment}', Finance\Payments\DestroyController::class)
        ->whereNumber('payment')
        ->middleware(['can:finance.update', 'throttle:10,1'])
        ->name('payments.destroy');

    Route::post('expedientes/{case}/gastos', Finance\Expenses\StoreController::class)
        ->whereNumber('case')
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('expenses.store');
    Route::delete('gastos/{expense}', Finance\Expenses\DestroyController::class)
        ->whereNumber('expense')
        ->middleware(['can:finance.update', 'throttle:10,1'])
        ->name('expenses.destroy');

    // Facturas — endpoints globales.
    Route::get('facturas', Finance\Invoices\IndexController::class)
        ->middleware('can:finance.view')
        ->name('invoices.index');
    Route::get('facturas/crear', Finance\Invoices\CreateController::class)
        ->middleware('can:finance.update')
        ->name('invoices.create');
    Route::post('facturas/preview', Finance\Invoices\PreviewController::class)
        ->middleware(['can:finance.update', 'throttle:60,1'])
        ->name('invoices.preview');
    Route::post('facturas', Finance\Invoices\StoreController::class)
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('invoices.store');
    Route::get('facturas/{invoice}', Finance\Invoices\ShowController::class)
        ->whereNumber('invoice')
        ->middleware('can:finance.view')
        ->name('invoices.show');
    Route::get('facturas/{invoice}/editar', Finance\Invoices\EditController::class)
        ->whereNumber('invoice')
        ->middleware('can:finance.update')
        ->name('invoices.edit');
    Route::put('facturas/{invoice}', Finance\Invoices\UpdateController::class)
        ->whereNumber('invoice')
        ->middleware(['can:finance.update', 'throttle:30,1'])
        ->name('invoices.update');
    Route::post('facturas/{invoice}/emitir', Finance\Invoices\IssueController::class)
        ->whereNumber('invoice')
        ->middleware(['can:finance.issueInvoice', 'throttle:10,1'])
        ->name('invoices.issue');
    Route::post('facturas/{invoice}/anular', Finance\Invoices\CancelController::class)
        ->whereNumber('invoice')
        ->middleware(['can:finance.cancelInvoice', 'throttle:10,1'])
        ->name('invoices.cancel');

    // Dashboard global de finanzas.
    Route::get('finanzas', Finance\IndexController::class)
        ->middleware('can:finance.view')
        ->name('finance.index');

    // -----------------------------------------------------------------
    // Fase 8 — Búsqueda global e informes.
    //
    // Reglas (CLAUDE.md sec. 13 + sec. 8):
    //   - El servicio aplica scope/permisos ANTES de devolver resultados.
    //     El frontend NO se usa para ocultar datos sensibles.
    //   - Throttle defensivo en /buscar.json (autocomplete) para limitar
    //     enumeración masiva si un usuario válido se ve comprometido.
    // -----------------------------------------------------------------
    Route::get('buscar', Search\IndexController::class)->name('search.index');
    Route::get('buscar.json', Search\AutocompleteController::class)
        ->middleware('throttle:60,1')
        ->name('search.autocomplete');
    Route::get('informes', Reports\IndexController::class)->name('reports.index');

    // -----------------------------------------------------------------
    // Fase 9 — Importación CSV/Excel (CLAUDE.md sec. 16).
    //
    // Operación administrativa peligrosa: solo `settings.manage` (admin).
    // Throttling agresivo (5,1) en mutaciones para limitar abuso.
    // -----------------------------------------------------------------
    Route::get('importaciones', Imports\IndexController::class)
        ->middleware('can:settings.manage')
        ->name('imports.index');
    Route::post('importaciones', Imports\StoreController::class)
        ->middleware(['can:settings.manage', 'throttle:5,1'])
        ->name('imports.store');
    Route::get('importaciones/{import}', Imports\ShowController::class)
        ->whereNumber('import')
        ->middleware('can:settings.manage')
        ->name('imports.show');
    Route::post('importaciones/{import}/ejecutar', Imports\ExecuteController::class)
        ->whereNumber('import')
        ->middleware(['can:settings.manage', 'throttle:5,1'])
        ->name('imports.execute');
});

require __DIR__.'/settings.php';
