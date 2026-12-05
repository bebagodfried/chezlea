<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage') ?? false;
    }

    public function rules(): array
    {
        return ['label' => ['required', 'string', 'max:255', 'unique:tables,label'], 'description' => ['nullable', 'string', 'max:255'], 'active' => ['sometimes', 'boolean']];
    }
}
