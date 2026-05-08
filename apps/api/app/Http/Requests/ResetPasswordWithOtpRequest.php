<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordWithOtpRequest extends FormRequest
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
            'otpToken' => ['required', 'string', 'min:1'],
            'otpCode'  => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function getOtpToken(): string
    {
        return $this->input('otpToken');
    }

    public function getOtpCode(): string
    {
        return $this->input('otpCode');
    }

    public function getPassword(): string
    {
        return $this->input('password');
    }
}
