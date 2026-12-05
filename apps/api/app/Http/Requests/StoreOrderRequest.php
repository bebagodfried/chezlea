<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cle_idempotence'    => ['nullable', 'uuid'],
            'type'               => ['required', 'string', Rule::in(['sur_place', 'a_emporter'])],
            'table_id'           => ['nullable', 'integer', 'exists:tables,id', 'required_if:type,sur_place'],
            'commentaire'        => ['nullable', 'string', 'max:1000'],
            'items'              => ['required', 'array', 'min:1'],
            'items.*.article_id' => ['required', 'integer', 'distinct', 'exists:articles,id'],
            'items.*.quantity'   => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
