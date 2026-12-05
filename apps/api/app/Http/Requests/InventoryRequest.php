<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.manage') ?? false;
    }

    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100'], 'stock' => ['nullable', Rule::in(['all', 'tracked', 'low', 'out', 'untracked'])], 'page' => ['nullable', 'integer', 'min:1'], 'movement_page' => ['nullable', 'integer', 'min:1']];
    }
}
