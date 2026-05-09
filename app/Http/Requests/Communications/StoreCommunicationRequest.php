<?php

namespace App\Http\Requests\Communications;

use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Models\ClientContact;
use App\Models\Communication;
use App\Models\Document;
use App\Models\LegalCase;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación + autorización para POST /expedientes/{case}/comunicaciones
 * (CLAUDE.md sec. 5 Fase 5).
 *
 * Reglas críticas:
 *  - `occurred_at` no puede ser muy futuro (>+5min): el timeline es histórico,
 *    los recordatorios viven en eventos/tareas (Fase 6).
 *  - `attachments` deben pertenecer al MISMO caso y el usuario debe poder
 *    verlos (DocumentPolicy::view). Sin esto un usuario podría enlazar
 *    documentos cross-case y filtrar metadata por inferencia.
 */
class StoreCommunicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');
        if (! $case instanceof LegalCase) {
            return false;
        }

        return $this->user()?->can('create', [Communication::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $futureCutoff = now()->addMinutes(5);

        return [
            'type' => ['required', Rule::in(CommunicationType::values())],
            'direction' => ['required', Rule::in(CommunicationDirection::values())],
            'occurred_at' => ['required', 'date', 'before_or_equal:'.$futureCutoff->toIso8601String()],
            'subject' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'next_action' => ['nullable', 'string', 'max:5000'],
            'visibility' => ['nullable', Rule::in(CommunicationVisibility::values())],
            'contact_id' => ['nullable', 'integer', 'exists:client_contacts,id', $this->contactBelongsToClientRule()],
            'attachments' => ['nullable', 'array', 'max:50'],
            'attachments.*' => ['integer', 'exists:documents,id', $this->attachmentBoundaryRule()],
        ];
    }

    /**
     * El contact_id debe pertenecer al cliente del caso. Sin esto, podría
     * filtrarse el set de contactos de OTROS clientes por inferencia.
     */
    private function contactBelongsToClientRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            $case = $this->route('case');
            if (! $case instanceof LegalCase) {
                return;
            }

            $belongs = ClientContact::query()
                ->where('id', $value)
                ->where('client_id', $case->client_id)
                ->exists();

            if (! $belongs) {
                $fail('El contacto debe pertenecer al cliente del expediente.');
            }
        };
    }

    /**
     * Cada documento adjuntado debe (a) pertenecer al MISMO caso, y (b) ser
     * visible para el usuario via DocumentPolicy::view. Si cualquiera falla,
     * el campo se rechaza.
     */
    private function attachmentBoundaryRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $case = $this->route('case');
            if (! $case instanceof LegalCase) {
                $fail('Expediente no resuelto.');

                return;
            }

            /** @var Document|null $doc */
            $doc = Document::query()->find($value);
            if ($doc === null) {
                // ya cubierto por exists, redundancia inocua.
                $fail('El documento adjuntado no existe.');

                return;
            }

            if ((int) $doc->case_id !== (int) $case->id) {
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
