<?php

namespace App\Http\Requests\Settings\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageUsers') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');
        $userId = $user instanceof User ? $user->id : $user;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => ['nullable', 'string', Password::defaults()],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $target = $this->route('user');
            if (! $target instanceof User) {
                return;
            }

            $isLastAdmin = $target->hasRole(UserRole::Admin->value)
                && User::query()
                    ->whereHas('roles', fn ($q) => $q->where('name', UserRole::Admin->value))
                    ->where('is_active', true)
                    ->whereNull('disabled_at')
                    ->count() === 1;

            if (! $isLastAdmin) {
                return;
            }

            $newRoles = $this->input('roles', []);
            if (! in_array(UserRole::Admin->value, $newRoles, true)) {
                $validator->errors()->add(
                    'roles',
                    'No se puede retirar el rol de administrador al último administrador activo.',
                );
            }

            if ($this->boolean('is_active') === false) {
                $validator->errors()->add(
                    'is_active',
                    'No se puede desactivar al último administrador activo.',
                );
            }
        });
    }
}
