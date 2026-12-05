<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'cle_idempotence' => ['required', 'uuid'],
            'nature'          => ['required', Rule::in(['initial', 'entree', 'sortie', 'inventaire'])],
            'quantite'        => ['required', 'integer', 'min:0', 'max:1000000000'],
            'stock_attendu'   => ['present', 'nullable', 'integer', 'min:0'],
            'motif'           => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
