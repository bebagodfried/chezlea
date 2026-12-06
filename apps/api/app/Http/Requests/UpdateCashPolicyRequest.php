<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCashPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') && ! $this->user()->hasRole('superviseur');
    }

    public function rules(): array
    {
        return [
            'modes'            => ['required', 'array:especes,mobile_money,carte,autre'],
            'modes.especes'    => ['required', 'boolean'], 'modes.mobile_money' => ['required', 'boolean'],
            'modes.carte'      => ['required', 'boolean'], 'modes.autre' => ['required', 'boolean'],
            'partial_payments' => ['required', 'boolean'], 'discounts' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && count(array_filter($this->input('modes'))) === 0) {
                $validator->errors()->add('modes', 'Conservez au moins un mode de règlement actif.');
            }
        }];
    }
}
