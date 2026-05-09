<?php

namespace App\Http\Requests\Communications;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Models\Communication;
use App\Models\Document;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación + autorización para PUT /comunicaciones/{communication}.
 *
 * Es un patch parcial: cualquier campo es nullable. Los chequeos de frontera
 * (cross-case, view del documento) se reaplican si vienen `attachments`.
 */
class UpdateCommunicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $com = $this->route('communication');
        if (! $com instanceof Communication) {
            return false;
        }

        return $this->user()?->can('update', $com) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $futureCutoff = now()->addMinutes(5);

        return [
            'type' => ['sometimes', Rule::in(CommunicationType::values())],
            'direction' => ['sometimes', Rule::in(CommunicationDirection::values())],
            'occurred_at' => ['sometimes', 'date', 'before_or_equal:'.$futureCutoff->toIso8601String()],
            'subject' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'next_action' => ['nullable', 'string', 'max:5000'],
            'visibility' => ['sometimes', Rule::in(CommunicationVisibility::values())],
            'contact_id' => ['nullable', 'integer', 'exists:client_contacts,id'],
            'attachments' => ['sometimes', 'array', 'max:50'],
            'attachments.*' => ['integer', 'exists:documents,id', $this->attachmentBoundaryRule()],
        ];
    }

    private function attachmentBoundaryRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            /** @var Communication|null $com */
            $com = $this->route('communication');
            if (! $com instanceof Communication) {
                return;
            }

            /** @var Document|null $doc */
            $doc = Document::query()->find($value);
            if ($doc === null) {
                $fail('El documento adjuntado no existe.');

                return;
            }

            if ((int) $doc->case_id !== (int) $com->case_id) {
                $fail('El documento adjuntado debe pertenecer al mismo expediente.');

                return;
            }

            $user = $this->user();
            if ($user === null || ! $user->can('view', $doc)) {
                $fail('No tiene permiso para adjuntar este documento.');
            }
        };
    }
}
