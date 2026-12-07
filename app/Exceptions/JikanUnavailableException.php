<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class JikanUnavailableException extends Exception
{
    private function __construct(Throwable $previous)
    {
        parent::__construct('The Jikan anime service request failed.', previous: $previous);
    }

    public static function fromThrowable(Throwable $previous): self
    {
        return new self($previous);
    }

    /**
     * @return array{external_service: string}
     */
    public function context(): array
    {
        return ['external_service' => 'Jikan'];
    }

    /**
     * Render the exception as an HTTP response.
     */
    public function render(Request $request): Response|JsonResponse
    {
        $message = 'External anime search is temporarily unavailable.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 503);
        }

        return response($message, 503);
    }
}
