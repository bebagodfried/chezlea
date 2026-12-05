<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PreparationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KitchenQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('kitchen.view') ?? false;
    }

    public function rules(): array
    {
        return ['status' => ['nullable', Rule::enum(PreparationStatus::class)], 'page' => ['sometimes', 'integer', 'min:1']];
    }
}
