<?php

namespace App\Http\Requests\EmailAccounts;

use App\Enums\EmailAccountEncryption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update con contraseña opcional: si el usuario deja `imap_password`
 * vacío, conservamos la existente. Esto evita forzar a recordar la
 * app password cada vez que cambia (por ejemplo) la etiqueta.
 */
class UpdateEmailAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('email.use') === true;
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            'imap_host' => ['required', 'string', 'max:200'],
            'imap_port' => ['required', 'integer', 'between:1,65535'],
            'imap_encryption' => [
                'required',
                Rule::in(array_map(fn (EmailAccountEncryption $e) => $e->value, EmailAccountEncryption::cases())),
            ],
            'imap_username' => ['required', 'string', 'max:255'],
            'imap_password' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
