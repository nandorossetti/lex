<?php

namespace App\Http\Requests\DocumentVersions;

use App\Models\Document;
use App\Rules\MimeMatchesExtension;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación + autorización para POST /documentos/{document}/versiones.
 *
 * Autorización: la subida de una versión nueva se trata como un `update`
 * (cambia el binario actual del documento) → DocumentPolicy::update.
 */
class StoreDocumentVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');
        if (! $document instanceof Document) {
            return false;
        }

        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return $user->can('update', $document) === true;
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
            'file' => [
                'required',
                'file',
                'mimetypes:'.implode(',', $allowedMimes),
                'max:'.$maxKilobytes,
                new MimeMatchesExtension,
            ],
            'change_note' => ['required', 'string', 'max:500'],
        ];
    }
}
