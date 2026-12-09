<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCashOutflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cash.manage') ?? false;
    }

    public function rules(): array
    {
        return ['cle_idempotence' => ['required', 'uuid'], 'session_caisse_id' => ['required', 'integer', 'exists:sessions_caisse,id'], 'montant' => ['required', \App\Support\Montant::REGLE, 'numeric', 'gt:0'], 'motif' => ['required', 'string', 'min:3', 'max:1000'], 'categorie' => ['required', \Illuminate\Validation\Rule::in(['achat', 'transport', 'retrait', 'autre'])], 'reference' => ['nullable', 'string', 'max:100']];
    }
}
