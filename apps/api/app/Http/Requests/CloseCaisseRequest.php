<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Montant;
use Illuminate\Foundation\Http\FormRequest;

class CloseCaisseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cash.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'montant_compte' => ['required', Montant::REGLE, 'numeric', 'min:0'],
            'motif_ecart'    => ['nullable', 'string', 'max:1000'],
        ];
    }
}
