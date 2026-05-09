<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class OtpRequest extends FormRequest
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
            'username' => ['sometimes', 'required_without:email', 'string', 'max:25'],
            'email'    => ['sometimes', 'required_without:username', 'email', 'max:254'],
        ];
    }

    public function getIdentifier(): string
    {
        return $this->input('username') ?? $this->input('email');
    }
}
