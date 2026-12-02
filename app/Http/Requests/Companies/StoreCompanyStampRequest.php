<?php

namespace App\Http\Requests\Companies;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Import ou remplacement du cachet d'une compagnie (fiche d'identité, 02/12/2026) : PNG, JPG ou
 * WebP, 2 Mo au plus. Le SVG est refusé, car il peut contenir du code.
 */
class StoreCompanyStampRequest extends FormRequest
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
            'stamp' => [
                'required',
                'file',
                'mimes:png,jpg,jpeg,webp',
                'mimetypes:image/png,image/jpeg,image/webp',
                'max:2048',
                'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stamp.required' => 'Choisissez une image.',
            'stamp.file' => 'Le fichier n\'a pas pu être lu.',
            'stamp.mimes' => 'Le cachet doit être une image PNG, JPG ou WebP.',
            'stamp.mimetypes' => 'Le cachet doit être une image PNG, JPG ou WebP.',
            'stamp.max' => 'Le cachet ne doit pas dépasser 2 Mo.',
            'stamp.dimensions' => 'L\'image doit mesurer entre 64 et 4 000 pixels de côté.',
        ];
    }
}
