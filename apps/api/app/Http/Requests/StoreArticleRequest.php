<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'            => ['required', 'string', 'max:255'],
            'price'           => ['required', 'integer', 'min:0', 'max:1000000000'],
            'familly_id'      => ['required', 'integer', 'exists:famillies,id'],
            'description'     => ['nullable', 'string', 'max:5000'],
            'image'           => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'extensions:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
            'tag'             => ['nullable', 'string', 'max:255'],
            'active'          => ['sometimes', 'boolean'],
            'unit'            => ['sometimes', 'required', 'string', 'max:32'],
            'stock_threshold' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000000'],
            'destockable'     => ['sometimes', 'boolean'],
            'stock_initial'   => ['exclude_unless:destockable,true', 'required_if:destockable,true', 'integer', 'min:0', 'max:1000000000'],
        ];
    }
}
