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
        return ($this->user()?->canTakeOrders() ?? false) && $this->user()->can('orders.create');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'owner_id'            => ['sometimes', 'integer', Rule::in([(int) $this->user()?->id])],
            'cle_idempotence'     => ['nullable', 'uuid'],
            'type'                => ['required', 'string', Rule::in(['sur_place', 'a_emporter'])],
            'table_id'            => ['nullable', 'integer', 'exists:tables,id', 'required_if:type,sur_place'],
            'commentaire'         => ['nullable', 'string', 'max:1000'],
            'items'               => ['required', 'array', 'min:1', 'max:100'],
            'items.*.article_id'  => ['required', 'integer', 'distinct', 'exists:articles,id'],
            'items.*.commentaire' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity'    => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return ['owner_id.in' => 'Cette commande appartient à un autre compte. Reconnectez-vous avec le compte d’origine.'];
    }
}
