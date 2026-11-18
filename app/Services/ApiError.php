<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An answer for the RankPilot install. $error is the stable code the app
 * understands (invalid_code, domain_taken, invalid_token, revoked,
 * envato_unavailable); the app shows its own translated message.
 */
class ApiError extends RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(public readonly string $error, public readonly int $status, string $message = '', public readonly array $extra = [])
    {
        parent::__construct($message !== '' ? $message : $error);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->error, 'message' => $this->getMessage(), ...$this->extra], $this->status);
    }
}
