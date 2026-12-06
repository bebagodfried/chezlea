<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Table;
use Illuminate\Validation\Rule;

class UpdateTableRequest extends StoreTableRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage') ?? false;
    }

    public function rules(): array
    {
        $rules          = parent::rules();
        $table          = $this->route('table');
        $rules['label'] = ['required', 'string', 'max:255', Rule::unique('tables', 'label')->ignore($table instanceof Table ? $table : null)];

        return $rules;
    }
}
