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
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'min:1'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function getEmail(): string
    {
        return $this->input('email');
    }

    public function getToken(): string
    {
        return $this->input('token');
    }

    public function getPassword(): string
    {
        return $this->input('password');
    }
}
