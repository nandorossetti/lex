<?php

namespace App\Http\Controllers\EmailAccounts;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, EmailAccount $emailAccount): RedirectResponse
    {
        Gate::authorize('delete', $emailAccount);

        $payload = [
            'account_id' => $emailAccount->id,
            'email' => $emailAccount->email,
        ];

        $emailAccount->delete();

        $this->audit->record(
            AuditAction::EmailAccountDeleted,
            $emailAccount,
            [],
            [],
            $payload,
            $request->user()->getKey(),
        );

        return redirect()
            ->route('email-accounts.index')
            ->with('status', 'Cuenta eliminada.');
    }
}
