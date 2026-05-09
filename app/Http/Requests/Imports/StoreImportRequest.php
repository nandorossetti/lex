<?php

namespace App\Http\Requests\Imports;

use Illuminate\Foundation\Http\FormRequest;

class StoreImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:clients_cases,clients'],
            // CSV ligero: max 5MB y mime de texto. Excel real lo añadiremos
            // en una fase posterior con php-spreadsheet si dirección lo pide.
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ];
    }
}
