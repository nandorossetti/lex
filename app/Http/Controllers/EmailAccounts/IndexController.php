<?php

namespace App\Http\Controllers\EmailAccounts;

use App\Enums\EmailAccountEncryption;
use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', EmailAccount::class);

        $accounts = EmailAccount::query()
            ->where('user_id', $request->user()->getKey())
            ->orderBy('label')
            ->get([
                'id', 'label', 'email', 'imap_host', 'imap_port',
                'imap_encryption', 'is_active', 'last_synced_at',
                'last_sync_error',
            ]);

        return Inertia::render('email-accounts/index', [
            'accounts' => $accounts,
            'options' => [
                'encryptions' => array_map(
                    fn (EmailAccountEncryption $e) => ['value' => $e->value, 'label' => $e->label()],
                    EmailAccountEncryption::cases(),
                ),
            ],
            'presets' => [
                ['name' => 'Gmail (con app password)', 'host' => 'imap.gmail.com', 'port' => 993, 'encryption' => 'ssl'],
                ['name' => 'Outlook / Office 365', 'host' => 'outlook.office365.com', 'port' => 993, 'encryption' => 'ssl'],
                ['name' => 'iCloud Mail', 'host' => 'imap.mail.me.com', 'port' => 993, 'encryption' => 'ssl'],
                ['name' => 'Yahoo Mail', 'host' => 'imap.mail.yahoo.com', 'port' => 993, 'encryption' => 'ssl'],
            ],
        ]);
    }
}
