<?php

namespace App\Http\Controllers\EmailAccounts;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Services\Email\MailboxClientInterface;
use App\Services\Security\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Endpoint AJAX (JSON) para probar las credenciales antes de guardar
 * o tras editar. Se invoca desde el form del cliente; devuelve la
 * cuenta de mensajes en INBOX si la conexión va bien, o un error en
 * texto plano si falla.
 */
class TestConnectionController extends Controller
{
    public function __construct(
        private readonly MailboxClientInterface $client,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request, EmailAccount $emailAccount): JsonResponse
    {
        Gate::authorize('view', $emailAccount);

        try {
            $count = $this->client->testConnection($emailAccount);

            $this->audit->record(
                AuditAction::EmailAccountTested,
                $emailAccount,
                [],
                [],
                ['account_id' => $emailAccount->id, 'inbox_count' => $count, 'ok' => true],
                $request->user()->getKey(),
            );

            return response()->json([
                'ok' => true,
                'inbox_count' => $count,
            ]);
        } catch (Throwable $e) {
            $this->audit->record(
                AuditAction::EmailAccountTested,
                $emailAccount,
                [],
                [],
                ['account_id' => $emailAccount->id, 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 240)],
                $request->user()->getKey(),
            );

            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}
