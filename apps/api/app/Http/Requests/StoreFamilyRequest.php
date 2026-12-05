<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Familly;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage') ?? false;
    }

    public function rules(): array
    {
        $family = $this->route('family');

        return [
            'name'        => ['required', 'string', 'max:255', Rule::unique('famillies', 'name')->ignore($family instanceof Familly ? $family : null)],
            'description' => ['nullable', 'string', 'max:255'],
            'active'      => ['sometimes', 'boolean'],
        ];
    }
}
