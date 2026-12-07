<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AnimeDataUnavailableException extends Exception
{
    private function __construct(
        string $message,
        private readonly string $dataPath,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function missing(string $dataPath): self
    {
        return new self('The anime dataset file is missing.', $dataPath);
    }

    public static function invalid(string $dataPath, Throwable $previous): self
    {
        return new self('The anime dataset could not be loaded.', $dataPath, $previous);
    }

    /**
     * @return array{anime_data_path: string}
     */
    public function context(): array
    {
        return ['anime_data_path' => $this->dataPath];
    }

    /**
     * Render the exception as an HTTP response.
     */
    public function render(Request $request): Response|JsonResponse
    {
        $message = 'Anime data is temporarily unavailable.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 503);
        }

        return response($message, 503);
    }
}
