<?php

namespace App\Http\Controllers\EmailAccounts;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmailAccounts\StoreEmailAccountRequest;
use App\Models\EmailAccount;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(StoreEmailAccountRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $account = new EmailAccount([
            'user_id' => $user->getKey(),
            'label' => $data['label'],
            'email' => $data['email'],
            'imap_host' => $data['imap_host'],
            'imap_port' => (int) $data['imap_port'],
            'imap_encryption' => $data['imap_encryption'],
            'imap_username' => $data['imap_username'],
            'is_active' => $data['is_active'] ?? true,
        ]);
        $account->setImapPassword($data['imap_password']);
        $account->save();

        $this->audit->record(
            AuditAction::EmailAccountCreated,
            $account,
            [],
            $account->only(['email', 'imap_host', 'imap_port', 'imap_encryption']),
            ['account_id' => $account->id],
            $user->getKey(),
        );

        return redirect()
            ->route('email-accounts.index')
            ->with('status', 'Cuenta de email guardada.');
    }
}
