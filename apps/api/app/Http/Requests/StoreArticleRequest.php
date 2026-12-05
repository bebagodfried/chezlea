<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage') ?? false;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255'], 'price' => ['required', 'integer', 'min:0', 'max:1000000000'], 'familly_id' => ['required', 'integer', 'exists:famillies,id'], 'description' => ['nullable', 'string', 'max:5000'], 'tag' => ['nullable', 'string', 'max:255']];
    }
}
