<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Montant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEncaissementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cash.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cle_idempotence'   => ['required', 'uuid'],
            'session_caisse_id' => ['required', 'integer', 'exists:sessions_caisse,id'],
            'order_ids'         => ['required', 'array', 'min:1'],
            'order_ids.*'       => ['required', 'integer', 'distinct', 'exists:orders,id'],
            'montant'           => ['required', Montant::REGLE, 'numeric', 'gt:0'],
            'montant_recu'      => ['nullable', 'prohibited_unless:mode,especes', Montant::REGLE, 'numeric', 'gte:montant'],
            'remise'            => ['nullable', Montant::REGLE, 'numeric', 'min:0'],
            'mode'              => ['required', 'string', Rule::in(['especes', 'mobile_money', 'carte', 'autre'])],
        ];
    }
}
