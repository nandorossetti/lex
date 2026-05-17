<?php

namespace App\Http\Controllers\Email;

use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Models\LegalCase;
use App\Services\Email\EmailLinker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Throwable;

class LinkController extends Controller
{
    public function __invoke(Request $request, EmailMessage $email, EmailLinker $linker): RedirectResponse
    {
        Gate::authorize('link', $email);

        $validated = $request->validate([
            'case_id' => ['required', 'integer', Rule::exists('cases', 'id')],
            'promote_attachments' => ['nullable', 'boolean'],
        ]);

        /** @var LegalCase $case */
        $case = LegalCase::query()->findOrFail($validated['case_id']);
        Gate::authorize('update', $case);

        try {
            $linker->link(
                $email,
                $case,
                $request->user(),
                (bool) ($validated['promote_attachments'] ?? false),
            );
        } catch (Throwable $e) {
            return back()->with('error', 'No se pudo vincular el email: '.$e->getMessage());
        }

        return redirect()
            ->route('email.show', $email)
            ->with('status', 'Email vinculado al expediente.');
    }
}
