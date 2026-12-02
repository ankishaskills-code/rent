<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class OtpException extends RuntimeException
{
    public function __construct(string $message, public int $status = 422, public ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        $headers = $this->retryAfter ? ['Retry-After' => $this->retryAfter] : [];

        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'retry_after' => $this->retryAfter,
        ], fn ($v) => $v !== null), $this->status, $headers);
    }
}
