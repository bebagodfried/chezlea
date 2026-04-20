<?php

declare(strict_types=1);

namespace app\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class AuthLoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::guest();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['string', 'sometimes', 'max:25'],
            'email'    => ['email', 'required_without:username', 'max:254'],
            'password' => ['string', 'required', 'max:100'],
            'remember' => ['boolean:false', 'sometimes'],
        ];
    }

    public function getIdentifier(): string
    {
        return $this->input('username') ?? $this->input('email');
    }
}
