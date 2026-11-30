<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Modification d'un compte (lot 1.2 ; étape A).
 *
 * La compagnie d'un compte ne change pas. Le rôle reste du même niveau : un compte de compagnie
 * ne devient pas Super Administrateur, et inversement.
 */
class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionName::UsersManage->value);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->route('user');
        $targetIsPlatform = $target?->isPlatformAccount() ?? false;

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($target)],
            'role' => [
                'sometimes',
                'required',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
                $targetIsPlatform
                    ? Rule::in([RoleName::SuperAdmin->value])
                    : Rule::notIn([RoleName::SuperAdmin->value]),
            ],
            'company_id' => ['prohibited'],
            'department_id' => ['sometimes', 'nullable', 'integer',
                Rule::exists('departments', 'id')->where('is_active', true)->where('company_id', $target?->company_id ?? 0)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Un compte existe déjà avec cette adresse e-mail.',
            'role.in' => 'Un compte de la plateforme garde le rôle Super Administrateur.',
            'role.not_in' => 'Un compte de compagnie ne peut pas devenir Super Administrateur.',
            'company_id.prohibited' => 'La compagnie d\'un compte ne peut pas être modifiée.',
            'department_id.exists' => 'Ce département n\'existe pas dans la compagnie du compte ou est désactivé.',
        ];
    }
}
