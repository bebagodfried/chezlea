<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'firstname' => ['required', 'string', 'min:2', 'max:225'],
            'lastname'  => ['required', 'string', 'min:2', 'max:225'],
            'email'     => ['required', 'email', 'max:225', Rule::unique('users', 'email')->ignore($userId)],
            'username'  => ['sometimes', 'string', 'min:3', 'max:225', Rule::unique('users', 'username')->ignore($userId)],
        ];
    }
}
