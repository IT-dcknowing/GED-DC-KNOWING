<?php

namespace App\Http\Requests\Organisation;

use App\Models\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_category_id' => ['required', 'integer', 'exists:document_categories,id'],
            'code' => ['required', 'string', 'max:10', Rule::unique('document_types', 'code')->where('company_id', $this->user()?->company_id)],
            'name' => ['required', 'string', 'max:120'],
            'requires_validation' => ['sometimes', 'boolean'],
            'file_extensions' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ];
    }
}
