<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('corrections.manage') ?? false;
    }

    public function rules(): array
    {
        return ['cle_idempotence' => ['required', 'uuid'], 'session_caisse_id' => ['required', 'integer', 'exists:sessions_caisse,id'], 'montant' => ['required', \App\Support\Montant::REGLE, 'numeric', 'gt:0'], 'motif' => ['required', 'string', 'min:3', 'max:1000']];
    }
}
