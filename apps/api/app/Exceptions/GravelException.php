<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class GravelException extends Exception
{
    protected $message = '';

    protected $code = 500;

    protected $errors = null;

    public function __construct($message = null, $code = 0, $errors = null)
    {
        parent::__construct($message, $code);
        $this->errors = $errors;
    }

    public function render(): JsonResponse
    {
        $render = [
            'success' => false,
            'message' => $this->message,
        ];

        if ($this->errors) {
            $render['errors'] = json_decode($this->errors);
        }

        return new JsonResponse(
            data: $render,
            status: $this->code,
        );
    }
}
