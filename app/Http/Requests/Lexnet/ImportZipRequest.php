<?php

namespace App\Http\Requests\Lexnet;

use App\Services\Lexnet\LexnetZipImporter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de la subida de un paquete LexNET.
 *
 * Solo aceptamos `.zip` (y mimetype consistente). El parser real (XML,
 * descriptor, archivos internos) corre en `LexnetZipImporter`. Aquí
 * nos limitamos a barreras baratas: extensión, MIME, peso.
 */
class ImportZipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lexnet.upload') === true;
    }

    public function rules(): array
    {
        $maxKb = (int) (LexnetZipImporter::MAX_ZIP_BYTES / 1024);

        return [
            'package' => [
                'required',
                'file',
                'mimetypes:application/zip,application/x-zip-compressed,application/octet-stream',
                'mimes:zip',
                'max:'.$maxKb,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'package.required' => 'Selecciona un paquete LexNET (.zip).',
            'package.mimetypes' => 'El archivo debe ser un ZIP válido.',
            'package.mimes' => 'El archivo debe tener extensión .zip.',
            'package.max' => 'El paquete supera el tamaño máximo permitido.',
        ];
    }
}
