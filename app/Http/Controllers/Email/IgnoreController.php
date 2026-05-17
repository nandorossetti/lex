<?php

namespace App\Http\Controllers\Email;

use App\Enums\AuditAction;
use App\Enums\EmailMessageStatus;
use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IgnoreController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, EmailMessage $email): RedirectResponse
    {
        Gate::authorize('ignore', $email);

        $email->update(['status' => EmailMessageStatus::Ignorado->value]);

        $this->audit->record(
            AuditAction::EmailIgnored,
            $email,
            [],
            ['status' => EmailMessageStatus::Ignorado->value],
            ['email_message_id' => $email->id],
            $request->user()->getKey(),
        );

        return back()->with('status', 'Email marcado como ignorado.');
    }
}
