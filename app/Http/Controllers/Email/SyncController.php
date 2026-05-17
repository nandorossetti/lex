<?php

namespace App\Http\Controllers\Email;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Services\Email\EmailSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Disparo MANUAL de sincronización para una cuenta concreta.
 * Trae headers de mensajes nuevos en INBOX. El cuerpo y los adjuntos
 * NO se descargan aquí — eso ocurre al vincular el email a un
 * expediente.
 */
class SyncController extends Controller
{
    public function __invoke(Request $request, EmailAccount $emailAccount, EmailSyncService $sync): RedirectResponse
    {
        Gate::authorize('sync', $emailAccount);

        try {
            $result = $sync->syncAccount($emailAccount);
        } catch (Throwable $e) {
            return back()->with(
                'error',
                'No se pudo sincronizar: '.$e->getMessage(),
            );
        }

        return back()->with(
            'status',
            sprintf('Sincronización completada: %d nuevos / %d revisados.', $result['new'], $result['fetched']),
        );
    }
}
