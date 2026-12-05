<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCancellationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('orders.cancel') ?? false;
    }

    public function rules(): array
    {
        return ['cle_idempotence' => ['required', 'uuid'], 'order_item_ids' => ['required', 'array', 'min:1', 'max:1000'], 'order_item_ids.*' => ['required', 'integer', 'distinct'], 'motif' => ['required', 'string', 'min:3', 'max:1000'], 'restituer_stock' => ['required', 'boolean']];
    }
}
