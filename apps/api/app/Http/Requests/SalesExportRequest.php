<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SalesExportRequest extends SalesReportRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'format' => ['required', Rule::in(['csv', 'pdf'])], 'view' => ['sometimes', Rule::in(['articles', 'families', 'servers', 'types', 'payments', 'cancellations'])]];
    }
}
