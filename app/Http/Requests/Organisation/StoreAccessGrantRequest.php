<?php

namespace App\Http\Requests\Organisation;

use App\Models\Client;
use App\Models\Department;
use App\Models\Folder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Attribution d'un droit d'accès par périmètre (lot 2.4).
 *
 * Le périmètre est polymorphique : client, folder ou department.
 */
class StoreAccessGrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'grantable_type' => ['required', 'string', Rule::in([Client::class, Folder::class, Department::class])],
            'grantable_id' => ['required', 'integer'],
            'permission' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Sélectionnez un utilisateur.',
            'user_id.exists' => 'Cet utilisateur n\'existe pas.',
            'grantable_type.required' => 'Sélectionnez le type de périmètre.',
            'grantable_type.in' => 'Le type de périmètre est invalide.',
            'grantable_id.required' => 'Sélectionnez le périmètre.',
            'permission.required' => 'Saisissez la permission à accorder.',
        ];
    }
}
