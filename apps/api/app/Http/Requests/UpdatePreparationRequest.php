<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PreparationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreparationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('preparations.update', [$this->route('preparation'), $this->input('status')]) ?? false;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(PreparationStatus::class)], 'expected_status' => ['required', Rule::enum(PreparationStatus::class)]];
    }
}
