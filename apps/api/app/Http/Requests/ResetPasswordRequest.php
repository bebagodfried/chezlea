<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'resetToken' => ['required', 'string', 'min:1'],
            'password'   => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function getResetToken(): string
    {
        return $this->input('resetToken');
    }

    public function getPassword(): string
    {
        return $this->input('password');
    }
}
