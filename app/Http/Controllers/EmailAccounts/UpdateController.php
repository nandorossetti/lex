<?php

namespace App\Http\Controllers\EmailAccounts;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmailAccounts\UpdateEmailAccountRequest;
use App\Models\EmailAccount;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class UpdateController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(UpdateEmailAccountRequest $request, EmailAccount $emailAccount): RedirectResponse
    {
        Gate::authorize('update', $emailAccount);

        $data = $request->validated();

        $emailAccount->fill([
            'label' => $data['label'],
            'imap_host' => $data['imap_host'],
            'imap_port' => (int) $data['imap_port'],
            'imap_encryption' => $data['imap_encryption'],
            'imap_username' => $data['imap_username'],
            'is_active' => $data['is_active'] ?? $emailAccount->is_active,
        ]);

        if (! empty($data['imap_password'])) {
            $emailAccount->setImapPassword($data['imap_password']);
        }
        $emailAccount->save();

        $this->audit->record(
            AuditAction::EmailAccountUpdated,
            $emailAccount,
            [],
            $emailAccount->only(['label', 'imap_host', 'imap_port', 'imap_encryption']),
            ['account_id' => $emailAccount->id, 'password_changed' => ! empty($data['imap_password'])],
            $request->user()->getKey(),
        );

        return redirect()
            ->route('email-accounts.index')
            ->with('status', 'Cuenta actualizada.');
    }
}
