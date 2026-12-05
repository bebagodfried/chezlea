<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AuditQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('audit.view') ?? false;
    }

    public function rules(): array
    {
        return [
            'start_date'  => ['nullable', 'required_with:end_date', 'date_format:Y-m-d'],
            'end_date'    => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'actor_id'    => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'action'      => ['nullable', 'string', 'max:100'],
            'object_uuid' => ['nullable', 'uuid'],
            'page'        => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->filled('start_date') && $this->filled('end_date') && CarbonImmutable::parse($this->input('start_date'))->diffInDays(CarbonImmutable::parse($this->input('end_date'))) > 365) {
                $validator->errors()->add('end_date', 'La période ne peut pas dépasser 366 jours.');
            }
        }];
    }
}
