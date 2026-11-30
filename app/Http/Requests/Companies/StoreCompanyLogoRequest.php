<?php

namespace App\Http\Requests\Companies;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Import ou remplacement du logo d'une compagnie (étape C, M9) :
 * PNG, JPG ou WebP, 2 Mo au plus. Le SVG est refusé, car il peut contenir du code.
 */
class StoreCompanyLogoRequest extends FormRequest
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
            'logo' => [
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
            'logo.required' => 'Choisissez une image.',
            'logo.file' => 'Le fichier n\'a pas pu être lu.',
            'logo.mimes' => 'Le logo doit être une image PNG, JPG ou WebP.',
            'logo.mimetypes' => 'Le logo doit être une image PNG, JPG ou WebP.',
            'logo.max' => 'Le logo ne doit pas dépasser 2 Mo.',
            'logo.dimensions' => 'L\'image doit mesurer entre 64 et 4 000 pixels de côté.',
        ];
    }
}
