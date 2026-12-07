<?php

namespace App\Http\Controllers;

use App\Http\Requests\BrowseAnimeRequest;
use App\Http\Requests\RecommendationsByGenresRequest;
use App\Http\Requests\SearchAnimeRequest;
use App\Repositories\AnimeDataRepository;
use App\Support\ExternalUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AnimeController extends Controller
{
    public function __construct(private AnimeDataRepository $animeData) {}

    /**
     * Display the main AniMatch recommendation page.
     */
    public function index(): View
    {
        $topAnime = array_map(
            fn (array $anime): array => $this->forClient($anime),
            $this->animeData->top(24),
        );
        $initialBrowse = $this->animeData->paginate(
            genre: null,
            sort: 'score',
            page: 1,
            perPage: 16,
        );

        return view('welcome', [
            'topAnime' => $topAnime,
            'availableGenres' => $this->animeData->genres(),
            'availableTypes' => $this->animeData->types(),
            'initialBrowse' => [
                'data' => array_map(
                    fn (array $anime): array => $this->forClient($anime),
                    $initialBrowse['data'],
                ),
                'meta' => [
                    'current_page' => $initialBrowse['currentPage'],
                    'per_page' => $initialBrowse['perPage'],
                    'total' => $initialBrowse['total'],
                    'last_page' => $initialBrowse['lastPage'],
                ],
            ],
            'totalCount' => $this->animeData->count(),
        ]);
    }

    /**
     * Search anime from the preprocessed dataset.
     */
    public function search(SearchAnimeRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $query = Str::lower(trim($validated['q'] ?? ''));

        if ($query === '') {
            return response()->json([]);
        }

        $results = array_map(
            fn (array $anime): array => $this->forClient($anime),
            $this->animeData->search($query, (int) ($validated['limit'] ?? 8)),
        );

        return response()->json($results);
    }

    /**
     * Browse the full local dataset with optional genre and type filtering.
     */
    public function browse(BrowseAnimeRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $genre = isset($validated['genre']) ? trim($validated['genre']) : null;
        $type = isset($validated['type']) ? trim($validated['type']) : null;

        $result = $this->animeData->paginate(
            genre: $genre === '' ? null : $genre,
            sort: $validated['sort'] ?? 'popular',
            page: (int) ($validated['page'] ?? 1),
            perPage: (int) ($validated['per_page'] ?? 16),
            type: $type === '' ? null : $type,
        );

        return response()->json([
            'data' => array_map(
                fn (array $anime): array => $this->forClient($anime),
                $result['data'],
            ),
            'meta' => [
                'current_page' => $result['currentPage'],
                'per_page' => $result['perPage'],
                'total' => $result['total'],
                'last_page' => $result['lastPage'],
            ],
        ]);
    }

    /**
     * Select a random anime from the full local dataset.
     */
    public function random(): JsonResponse
    {
        $anime = $this->animeData->random();

        if ($anime === null) {
            return response()->json(['message' => 'No anime available in local dataset'], 404);
        }

        return response()->json($this->forClient($anime));
    }

    /**
     * Get recommendations for a specific anime ID from precomputed Cosine Similarity matrix.
     */
    public function recommendations(int $id): JsonResponse
    {
        $result = $this->animeData->recommendationsFor($id);

        if ($result === null) {
            return response()->json([
                'message' => 'Anime not found in local dataset',
            ], 404);
        }

        return response()->json([
            'strategy' => 'cosine_similarity',
            'source' => $this->forClient($result['source']),
            'recommendations' => array_map(
                fn (array $rec): array => $this->forClient($rec),
                $result['recommendations'],
            ),
        ]);
    }

    /**
     * Get genre-based fallback recommendations across the full local dataset.
     */
    public function recommendationsByGenres(RecommendationsByGenresRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $genres = array_values(array_filter(array_map(
            static fn (string $genre): string => trim($genre),
            explode(',', $validated['genres']),
        )));

        $matches = $this->animeData->recommendByGenres(
            genres: $genres,
            excludeId: isset($validated['exclude_id']) ? (int) $validated['exclude_id'] : null,
            excludeTitle: isset($validated['exclude_title']) ? trim($validated['exclude_title']) : null,
            limit: (int) ($validated['limit'] ?? 12),
        );

        $recommendations = array_map(function (array $entry): array {
            $anime = $this->forClient($entry['anime']);
            $anime['genreMatchScore'] = $entry['genreMatchScore'];

            return $anime;
        }, $matches);

        return response()->json([
            'strategy' => 'genre_fallback',
            'recommendations' => $recommendations,
        ]);
    }

    /**
     * Remove precomputed neighbors from client-facing payloads.
     *
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>
     */
    private function forClient(array $anime): array
    {
        unset($anime['recommendations']);
        $externalUrlHosts = (array) config('anime.external_url_hosts', []);

        foreach ([
            'image' => 'image',
            'anime_planet_url' => 'anime_planet',
            'samehadaku_url' => 'samehadaku',
            'trailer' => 'trailer',
        ] as $field => $hostGroup) {
            if (array_key_exists($field, $anime)) {
                $anime[$field] = ExternalUrl::allow(
                    is_string($anime[$field]) ? $anime[$field] : null,
                    (array) ($externalUrlHosts[$hostGroup] ?? []),
                ) ?? '';
            }
        }

        $anime['dataSource'] = 'local';

        return $anime;
    }
}
