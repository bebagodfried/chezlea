<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class ApiException extends Exception
{
    public function render(): JsonResponse
    {
        return new JsonResponse(
            data: [
                'message' => $this->message,
                'code'    => $this->code,
            ],
            status: $this->code,
        );
    }
}
