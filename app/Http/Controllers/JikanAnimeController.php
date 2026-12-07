<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExternalSearchAnimeRequest;
use App\Services\JikanAnimeService;
use Illuminate\Http\JsonResponse;

class JikanAnimeController extends Controller
{
    public function __construct(private JikanAnimeService $jikanAnime) {}

    /**
     * Search the external anime catalog through the backend integration.
     */
    public function index(ExternalSearchAnimeRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $anime = $this->jikanAnime->search(trim($validated['q']));

        return response()->json([
            'data' => $anime,
            'meta' => [
                'source' => 'jikan',
                'count' => count($anime),
            ],
        ]);
    }
}
