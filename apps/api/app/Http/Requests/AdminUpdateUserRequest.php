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
        return $this->user()?->hasRole('admin') && ! $this->user()->hasRole('superviseur');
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
            'active'    => ['sometimes', 'boolean'],
            'roles'     => ['sometimes', 'array', 'size:1'],
            'roles.*'   => ['required', 'string', 'not_in:cuisine', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'username'  => ['sometimes', 'string', 'min:3', 'max:225', Rule::unique('users', 'username')->ignore($userId)],
        ];
    }
}
