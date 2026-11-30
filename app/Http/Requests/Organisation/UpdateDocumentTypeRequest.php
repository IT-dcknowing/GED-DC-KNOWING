<?php

namespace App\Http\Requests\Organisation;

use App\Models\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'requires_validation' => ['sometimes', 'boolean'],
            'file_extensions' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'code' => ['sometimes', Rule::unique('document_types', 'code')->where('company_id', $this->user()?->company_id)->ignore($this->route('documentType'))],
        ];
    }
}
