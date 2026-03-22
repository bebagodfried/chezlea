<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'      => ['required', 'string', 'min:2', 'max:225', 'unique:users,name'],
            'email'     => ['required', 'email', 'max:225', 'unique:users,email'],
            'password'  => ['confirmed', Password::required()->mixedCase()->symbols()->numbers()],
        ];
    }
}
