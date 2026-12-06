<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreComplementRequest extends StoreOrderRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->canTakeOrders() ?? false) && $this->user()->can('orders.complement', $this->route('order'));
    }

    public function rules(): array
    {
        return [
            'owner_id'            => ['sometimes', 'integer', Rule::in([(int) $this->user()?->id])],
            'cle_idempotence'     => ['required', 'uuid'],
            'commentaire'         => ['nullable', 'string', 'max:1000'],
            'items'               => ['required', 'array', 'min:1', 'max:100'],
            'items.*.article_id'  => ['required', 'integer', 'distinct', 'exists:articles,id'],
            'items.*.quantity'    => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.commentaire' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
