<?php

namespace App\Http\Requests\Documents;

use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\LegalCase;
use App\Rules\MimeMatchesExtension;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación + autorización para POST /expedientes/{case}/documentos.
 *
 * Autorización:
 *  - Delega en `DocumentPolicy::create` (que requiere `documents.upload` +
 *    poder ver el caso).
 *
 * Reglas:
 *  - whitelist de mime (`config('lex.documents.allowed_mimes')`).
 *  - tamaño máximo configurable (`max_size_mb`).
 *  - regla custom `MimeMatchesExtension` para detectar masquerades.
 *
 * Restricción contabilidad:
 *  - Solo puede subir `factura` o `justificante_pago`.
 */
class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');
        if (! $case instanceof LegalCase) {
            return false;
        }

        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if (! $user->can('create', [Document::class, $case])) {
            return false;
        }

        // Restricción funcional: contabilidad solo puede subir documentos
        // financieros (factura/justificante_pago). Decidimos en authorize
        // (devuelve 403) en vez de withValidator (devolvería 302+session error
        // en requests HTML). Si tiene también admin no aplica la restricción.
        if (
            $user->hasRole(UserRole::Contabilidad->value)
            && ! $user->hasRole(UserRole::Admin->value)
            && ! $user->hasRole(UserRole::Direccion->value)
        ) {
            $allowed = [
                DocumentTypeEnum::Factura->value,
                DocumentTypeEnum::JustificantePago->value,
            ];
            $type = (string) $this->input('document_type');
            if (! in_array($type, $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKilobytes = ((int) config('lex.documents.max_size_mb', 50)) * 1024;
        /** @var list<string> $allowedMimes */
        $allowedMimes = (array) config('lex.documents.allowed_mimes', []);

        return [
            'title' => ['required', 'string', 'max:255'],
            'document_type' => ['required', Rule::in(DocumentTypeEnum::values())],
            'status' => ['nullable', Rule::in(DocumentStatus::values())],
            'document_date' => ['nullable', 'date'],
            'confidentiality_level' => ['nullable', Rule::in(ConfidentialityLevel::values())],
            'file' => [
                'required',
                'file',
                'mimetypes:'.implode(',', $allowedMimes),
                'max:'.$maxKilobytes,
                new MimeMatchesExtension,
            ],
        ];
    }
}
