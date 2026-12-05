<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Montant;
use Illuminate\Foundation\Http\FormRequest;

class OpenCaisseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'fond_initial'        => ['required', Montant::REGLE, 'numeric', 'min:0'],
            'date_operationnelle' => ['required', 'date'],
        ];
    }
}
