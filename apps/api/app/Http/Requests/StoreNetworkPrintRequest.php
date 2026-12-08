<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreNetworkPrintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canTakeOrders() || $this->user()?->canOperateCash();
    }

    public function rules(): array
    {
        return [
            'type'        => ['required', 'in:preparation,receipt,table'],
            'id'          => ['required_unless:type,table', 'integer', 'min:1'],
            'key'         => ['required_if:type,preparation', 'uuid'],
            'order_ids'   => ['required_if:type,table', 'array', 'min:1', 'max:50'],
            'order_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }
}
