<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CorrectionQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('corrections.manage') ?? false;
    }

    public function rules(): array
    {
        return ['order' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1'], 'status' => ['nullable', \Illuminate\Validation\Rule::in(['pending', 'paid', 'cancelled'])]];
    }
}
