<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SalesReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sales.view') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        if ($user?->canOperateCash()) {
            $this->merge(['cashier_id' => $user->id, 'server_id' => null]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'period'            => ['nullable', Rule::in(['today', 'week', 'month', 'custom'])],
            'start_date'        => ['nullable', 'required_with:end_date', 'required_if:period,custom', 'date_format:Y-m-d'],
            'end_date'          => ['nullable', 'required_with:start_date', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'order_type'        => ['nullable', Rule::in(['sur_place', 'a_emporter'])],
            'server_id'         => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'cashier_id'        => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'cancellation_page' => ['nullable', 'integer', 'min:1'],
            'per_page'          => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('start_date') || ! $this->filled('end_date')) {
                return;
            }
            if (CarbonImmutable::parse($this->string('start_date')->toString())->diffInDays(CarbonImmutable::parse($this->string('end_date')->toString())) > 365) {
                $validator->errors()->add('end_date', 'La période ne peut pas dépasser 366 jours.');
            }
        }];
    }
}
