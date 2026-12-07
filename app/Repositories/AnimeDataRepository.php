<?php

namespace App\Repositories;

use App\Exceptions\AnimeDataUnavailableException;
use App\Models\Anime;
use App\Models\Genre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use UnexpectedValueException;

class AnimeDataRepository
{
    /**
     * @var array{anime: array<int, array<string, mixed>>, idIndex: array<int, int>}|null
     */
    private ?array $payload = null;

    private string $dataPath;

    private string $driver;

    /**
     * Create a new class instance.
     */
    public function __construct(?string $dataPath = null, ?string $driver = null)
    {
        $this->dataPath = $dataPath ?? (string) config('anime.data_path');
        $this->driver = $driver ?? ($dataPath !== null ? 'json' : (string) config('anime.driver', 'database'));
    }

    public function count(): int
    {
        if ($this->usesDatabase()) {
            return $this->databaseMeta()['count'];
        }

        return count($this->payload()['anime']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function top(int $limit): array
    {
        if ($this->usesDatabase()) {
            return $this->guardDatabase(fn (): array => Anime::query()
                ->with('genres:id,name')
                ->orderBy('popularity_rank')
                ->limit($limit)
                ->get()
                ->map(static fn (Anime $anime): array => $anime->toDatasetArray())
                ->all());
        }

        return array_slice($this->payload()['anime'], 0, $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 8): array
    {
        $rawQuery = Str::lower(trim($query));

        if ($rawQuery === '') {
            return [];
        }

        $aliases = (array) config('anime.search_aliases', []);
        $normalizedQuery = isset($aliases[$rawQuery]) && is_string($aliases[$rawQuery])
            ? Str::lower(trim($aliases[$rawQuery]))
            : $rawQuery;
        $isAcronymCandidate = preg_match('/^[a-z0-9]{2,6}$/', $rawQuery) === 1;

        $queryTokens = array_values(array_filter(
            preg_split('/\s+/', $normalizedQuery) ?: [],
            static fn (string $token): bool => $token !== '',
        ));

        if ($this->usesDatabase()) {
            return $this->searchDatabase($rawQuery, $normalizedQuery, $isAcronymCandidate, $queryTokens, $limit);
        }

        $candidates = [];

        foreach ($this->payload()['anime'] as $position => $anime) {
            $rank = $this->scoreSearchMatch($anime, $rawQuery, $normalizedQuery, $isAcronymCandidate, $queryTokens);

            if ($rank !== null) {
                $candidates[] = [
                    'anime' => $anime,
                    'rank' => $rank,
                    'score' => (float) ($anime['score'] ?? 0),
                    'position' => $position,
                ];
            }
        }

        return $this->sortAndSliceCandidates($candidates, $limit);
    }

    /**
     * Find genre-similar anime across the full local dataset for external/fallback references.
     *
     * @param  array<int, string>  $genres
     * @return array<int, array{anime: array<string, mixed>, genreMatchScore: int}>
     */
    public function recommendByGenres(
        array $genres,
        ?int $excludeId = null,
        ?string $excludeTitle = null,
        int $limit = 12,
    ): array {
        $targetGenres = array_values(array_unique(array_filter(array_map(
            static fn (string $genre): string => Str::lower(trim($genre)),
            $genres,
        ))));

        if ($targetGenres === []) {
            return [];
        }

        $excludedPrefix = $excludeTitle !== null ? $this->normalizeFranchisePrefix($excludeTitle) : '';

        if ($this->usesDatabase()) {
            return $this->recommendByGenresDatabase($targetGenres, $excludeId, $excludedPrefix, $limit);
        }

        $candidates = [];

        foreach ($this->payload()['anime'] as $position => $anime) {
            if ($excludeId !== null && (int) ($anime['id'] ?? 0) === $excludeId) {
                continue;
            }

            $title = (string) ($anime['title'] ?? $anime['name'] ?? '');

            if ($excludedPrefix !== '' && $this->matchesFranchisePrefix($title, $excludedPrefix)) {
                continue;
            }

            $itemGenres = array_values(array_unique(array_filter(array_map(
                static fn (mixed $genre): string => Str::lower(trim((string) $genre)),
                (array) ($anime['genres'] ?? []),
            ))));

            if ($itemGenres === []) {
                continue;
            }

            $sharedCount = count(array_intersect($targetGenres, $itemGenres));

            if ($sharedCount === 0) {
                continue;
            }

            $unionCount = count(array_unique(array_merge($targetGenres, $itemGenres)));
            $jaccard = $unionCount > 0 ? $sharedCount / $unionCount : 0.0;

            $candidates[] = [
                'anime' => $anime,
                'jaccard' => $jaccard,
                'score' => (float) ($anime['score'] ?? 0),
                'position' => $position,
            ];
        }

        usort($candidates, function (array $left, array $right): int {
            return ($right['jaccard'] <=> $left['jaccard'])
                ?: ($right['score'] <=> $left['score'])
                ?: ($left['position'] <=> $right['position']);
        });

        return array_map(
            static fn (array $candidate): array => [
                'anime' => $candidate['anime'],
                'genreMatchScore' => (int) round($candidate['jaccard'] * 100),
            ],
            array_slice($candidates, 0, $limit),
        );
    }

    /**
     * @return array<int, string>
     */
    public function genres(): array
    {
        if ($this->usesDatabase()) {
            return $this->databaseMeta()['genres'];
        }

        $counts = [];

        foreach ($this->payload()['anime'] as $anime) {
            foreach ((array) ($anime['genres'] ?? []) as $genre) {
                $label = trim((string) $genre);

                if ($label !== '') {
                    $counts[$label] = ($counts[$label] ?? 0) + 1;
                }
            }
        }

        $genres = array_keys($counts);
        sort($genres, SORT_NATURAL | SORT_FLAG_CASE);

        return $genres;
    }

    /**
     * @return array<int, string>
     */
    public function types(): array
    {
        if ($this->usesDatabase()) {
            return $this->databaseMeta()['types'];
        }

        $present = [];

        foreach ($this->payload()['anime'] as $anime) {
            $type = trim((string) ($anime['type'] ?? ''));

            if ($type !== '') {
                $present[$type] = true;
            }
        }

        return $this->orderTypes(array_keys($present));
    }

    /**
     * @return array{
     *     data: array<int, array<string, mixed>>,
     *     currentPage: int,
     *     perPage: int,
     *     total: int,
     *     lastPage: int
     * }
     */
    public function paginate(
        ?string $genre,
        string $sort,
        int $page,
        int $perPage,
        ?string $type = null,
    ): array {
        if ($this->usesDatabase()) {
            return $this->paginateDatabase($genre, $sort, $page, $perPage, $type);
        }

        $animeList = $this->payload()['anime'];

        if ($genre !== null) {
            $normalizedGenre = Str::lower($genre);
            $animeList = array_values(array_filter(
                $animeList,
                fn (array $anime): bool => in_array(
                    $normalizedGenre,
                    array_map(
                        fn (mixed $item): string => Str::lower((string) $item),
                        (array) ($anime['genres'] ?? []),
                    ),
                    true,
                ),
            ));
        }

        if ($type !== null) {
            $normalizedType = Str::lower($type);
            $animeList = array_values(array_filter(
                $animeList,
                static fn (array $anime): bool => Str::lower(trim((string) ($anime['type'] ?? ''))) === $normalizedType,
            ));
        }

        if ($sort === 'score') {
            usort($animeList, function (array $left, array $right): int {
                return ((float) ($right['score'] ?? 0) <=> (float) ($left['score'] ?? 0))
                    ?: ((int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0));
            });
        } elseif ($sort === 'newest') {
            usort($animeList, function (array $left, array $right): int {
                return ((int) ($right['year'] ?? 0) <=> (int) ($left['year'] ?? 0))
                    ?: ((float) ($right['score'] ?? 0) <=> (float) ($left['score'] ?? 0))
                    ?: ((int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0));
            });
        }

        $total = count($animeList);

        return [
            'data' => array_slice($animeList, ($page - 1) * $perPage, $perPage),
            'currentPage' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'lastPage' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function random(): ?array
    {
        if ($this->usesDatabase()) {
            return $this->guardDatabase(function (): ?array {
                $total = Anime::query()->count();

                if ($total === 0) {
                    return null;
                }

                $offset = random_int(0, $total - 1);
                $anime = Anime::query()
                    ->with('genres:id,name')
                    ->orderBy('id')
                    ->offset($offset)
                    ->limit(1)
                    ->first();

                return $anime?->toDatasetArray();
            });
        }

        $animeList = $this->payload()['anime'];

        if ($animeList === []) {
            return null;
        }

        return $animeList[array_rand($animeList)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        if ($this->usesDatabase()) {
            return $this->guardDatabase(function () use ($id): ?array {
                $anime = Anime::query()
                    ->with(['genres:id,name', 'recommendedAnimes:id'])
                    ->find($id);

                if ($anime === null) {
                    return null;
                }

                $data = $anime->toDatasetArray();
                $data['recommendations'] = $anime->recommendedAnimes
                    ->map(static fn (Anime $rec): array => [
                        'id' => (int) $rec->id,
                        'match' => (float) $rec->pivot->match_score,
                    ])
                    ->values()
                    ->all();

                return $data;
            });
        }

        $payload = $this->payload();
        $index = $payload['idIndex'][$id] ?? null;

        return $index === null ? null : $payload['anime'][$index];
    }

    /**
     * Retrieve an anime together with its hydrated precomputed recommendations without N+1 queries.
     *
     * @return array{source: array<string, mixed>, recommendations: array<int, array<string, mixed>>}|null
     */
    public function recommendationsFor(int $id): ?array
    {
        if ($this->usesDatabase()) {
            return $this->guardDatabase(function () use ($id): ?array {
                $source = Anime::query()
                    ->with([
                        'genres:id,name',
                        'recommendedAnimes.genres:id,name',
                    ])
                    ->find($id);

                if ($source === null) {
                    return null;
                }

                $recommendations = $source->recommendedAnimes
                    ->map(static function (Anime $rec): array {
                        $item = $rec->toDatasetArray();
                        $item['matchScore'] = round((float) $rec->pivot->match_score);

                        return $item;
                    })
                    ->values()
                    ->all();

                return [
                    'source' => $source->toDatasetArray(),
                    'recommendations' => $recommendations,
                ];
            });
        }

        $targetAnime = $this->find($id);

        if ($targetAnime === null) {
            return null;
        }

        $recommendations = [];

        foreach ((array) ($targetAnime['recommendations'] ?? []) as $rec) {
            $recId = $rec['id'] ?? null;

            if ($recId !== null && ($recAnime = $this->find((int) $recId)) !== null) {
                $recAnime['matchScore'] = round((float) ($rec['match'] ?? 85));
                $recommendations[] = $recAnime;
            }
        }

        return [
            'source' => $targetAnime,
            'recommendations' => $recommendations,
        ];
    }

    private function usesDatabase(): bool
    {
        return $this->driver === 'database';
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function guardDatabase(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            throw AnimeDataUnavailableException::invalid(
                'database:'.(string) config('database.default'),
                $exception,
            );
        }
    }

    /**
     * @return array{count: int, genres: array<int, string>, types: array<int, string>}
     */
    private function databaseMeta(): array
    {
        return $this->guardDatabase(function (): array {
            $cacheStore = (string) config('anime.cache_store', 'file');
            $cacheTtl = (int) config('anime.cache_ttl', 86400);

            return Cache::store($cacheStore)->remember(
                'anime-db:meta:v1',
                $cacheTtl,
                function (): array {
                    $types = Anime::query()
                        ->where('type', '!=', '')
                        ->distinct()
                        ->pluck('type')
                        ->map(static fn (mixed $value): string => trim((string) $value))
                        ->filter(static fn (string $value): bool => $value !== '')
                        ->values()
                        ->all();

                    return [
                        'count' => Anime::query()->count(),
                        'genres' => Genre::query()->orderBy('name')->pluck('name')->values()->all(),
                        'types' => $this->orderTypes($types),
                    ];
                },
            );
        });
    }

    /**
     * @param  array<int, string>  $queryTokens
     * @return array<int, array<string, mixed>>
     */
    private function searchDatabase(
        string $rawQuery,
        string $normalizedQuery,
        bool $isAcronymCandidate,
        array $queryTokens,
        int $limit,
    ): array {
        return $this->guardDatabase(function () use ($rawQuery, $normalizedQuery, $isAcronymCandidate, $queryTokens, $limit): array {
            $escapedNormalized = $this->escapeLike($normalizedQuery);
            $escapedRaw = $this->escapeLike($rawQuery);
            $candidateLimit = max(120, $limit * 4);
            $matchingGenreIds = Genre::query()
                ->where('name_lower', 'like', "%{$escapedNormalized}%")
                ->pluck('id')
                ->all();

            $rows = Anime::query()
                ->with('genres:id,name')
                ->where(function (Builder $builder) use (
                    $rawQuery,
                    $escapedNormalized,
                    $escapedRaw,
                    $isAcronymCandidate,
                    $queryTokens,
                    $matchingGenreIds,
                ): void {
                    $builder->where('title_lower', 'like', "%{$escapedNormalized}%")
                        ->orWhere('studio_lower', 'like', "%{$escapedNormalized}%");

                    if ($matchingGenreIds !== []) {
                        $builder->orWhereIn('id', function ($subquery) use ($matchingGenreIds): void {
                            $subquery->select('anime_id')
                                ->from('anime_genre')
                                ->whereIn('genre_id', $matchingGenreIds);
                        });
                    }

                    if ($isAcronymCandidate) {
                        $builder->orWhere('acronym', $rawQuery);

                        if (strlen($rawQuery) >= 3) {
                            $builder->orWhere('acronym', 'like', "{$escapedRaw}%");
                        }
                    }

                    if (count($queryTokens) > 1) {
                        $builder->orWhere(function (Builder $tokenQuery) use ($queryTokens): void {
                            foreach ($queryTokens as $token) {
                                $escapedToken = $this->escapeLike($token);
                                $tokenQuery->where('title_lower', 'like', "%{$escapedToken}%");
                            }
                        });
                    }
                })
                ->orderBy('popularity_rank')
                ->limit($candidateLimit)
                ->get();

            $candidates = [];

            foreach ($rows as $animeModel) {
                $anime = $animeModel->toDatasetArray();
                $rank = $this->scoreSearchMatch($anime, $rawQuery, $normalizedQuery, $isAcronymCandidate, $queryTokens);

                if ($rank !== null) {
                    $candidates[] = [
                        'anime' => $anime,
                        'rank' => $rank,
                        'score' => (float) $animeModel->score,
                        'position' => (int) $animeModel->popularity_rank,
                    ];
                }
            }

            return $this->sortAndSliceCandidates($candidates, $limit);
        });
    }

    /**
     * @param  array<int, string>  $targetGenres
     * @return array<int, array{anime: array<string, mixed>, genreMatchScore: int}>
     */
    private function recommendByGenresDatabase(
        array $targetGenres,
        ?int $excludeId,
        string $excludedPrefix,
        int $limit,
    ): array {
        return $this->guardDatabase(function () use ($targetGenres, $excludeId, $excludedPrefix, $limit): array {
            $genreIds = Genre::query()
                ->whereIn('name_lower', $targetGenres)
                ->pluck('id')
                ->all();

            if ($genreIds === []) {
                return [];
            }

            $targetCount = count($genreIds);
            $genreCountsSubquery = DB::table('anime_genre')
                ->select('anime_id', DB::raw('COUNT(*) as total_genres'))
                ->groupBy('anime_id');

            $rows = DB::table('anime_genre')
                ->join('animes', 'animes.id', '=', 'anime_genre.anime_id')
                ->joinSub($genreCountsSubquery, 'genre_totals', function ($join): void {
                    $join->on('genre_totals.anime_id', '=', 'animes.id');
                })
                ->whereIn('anime_genre.genre_id', $genreIds)
                ->when($excludeId !== null, static fn ($query) => $query->where('animes.id', '!=', $excludeId))
                ->groupBy(
                    'animes.id',
                    'animes.title',
                    'animes.score',
                    'animes.popularity_rank',
                    'genre_totals.total_genres',
                )
                ->select([
                    'animes.id',
                    'animes.title',
                    'animes.score',
                    'animes.popularity_rank',
                    'genre_totals.total_genres',
                    DB::raw('COUNT(DISTINCT anime_genre.genre_id) as shared_count'),
                ])
                ->get();

            $scored = [];

            foreach ($rows as $row) {
                $title = (string) $row->title;

                if ($excludedPrefix !== '' && $this->matchesFranchisePrefix($title, $excludedPrefix)) {
                    continue;
                }

                $sharedCount = (int) $row->shared_count;
                $unionCount = $targetCount + (int) $row->total_genres - $sharedCount;
                $jaccard = $unionCount > 0 ? $sharedCount / $unionCount : 0.0;

                $scored[] = [
                    'id' => (int) $row->id,
                    'jaccard' => $jaccard,
                    'score' => (float) $row->score,
                    'position' => (int) $row->popularity_rank,
                ];
            }

            usort($scored, static function (array $left, array $right): int {
                return ($right['jaccard'] <=> $left['jaccard'])
                    ?: ($right['score'] <=> $left['score'])
                    ?: ($left['position'] <=> $right['position']);
            });

            $selected = array_slice($scored, 0, $limit);

            if ($selected === []) {
                return [];
            }

            $selectedIds = array_column($selected, 'id');
            $modelsById = Anime::query()
                ->with('genres:id,name')
                ->whereIn('id', $selectedIds)
                ->get()
                ->keyBy('id');

            $results = [];

            foreach ($selected as $entry) {
                $model = $modelsById->get($entry['id']);

                if ($model instanceof Anime) {
                    $results[] = [
                        'anime' => $model->toDatasetArray(),
                        'genreMatchScore' => (int) round($entry['jaccard'] * 100),
                    ];
                }
            }

            return $results;
        });
    }

    /**
     * @return array{
     *     data: array<int, array<string, mixed>>,
     *     currentPage: int,
     *     perPage: int,
     *     total: int,
     *     lastPage: int
     * }
     */
    private function paginateDatabase(
        ?string $genre,
        string $sort,
        int $page,
        int $perPage,
        ?string $type,
    ): array {
        return $this->guardDatabase(function () use ($genre, $sort, $page, $perPage, $type): array {
            $query = Anime::query();

            if ($genre !== null) {
                $normalizedGenre = Str::lower($genre);
                $query->whereHas('genres', static function (Builder $genreQuery) use ($normalizedGenre): void {
                    $genreQuery->where('name_lower', $normalizedGenre);
                });
            }

            if ($type !== null) {
                $canonicalType = $this->resolveCanonicalType($type);

                if ($canonicalType !== null) {
                    $query->where('type', $canonicalType);
                } else {
                    $query->whereRaw('LOWER(type) = ?', [Str::lower($type)]);
                }
            }

            $total = (clone $query)->count();

            if ($sort === 'score') {
                $query->orderByDesc('score')->orderBy('id');
            } elseif ($sort === 'newest') {
                $query->orderByDesc('year')->orderByDesc('score')->orderBy('id');
            } else {
                $query->orderBy('popularity_rank');
            }

            $items = $query
                ->with('genres:id,name')
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->get()
                ->map(static fn (Anime $anime): array => $anime->toDatasetArray())
                ->all();

            return [
                'data' => $items,
                'currentPage' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'lastPage' => max(1, (int) ceil($total / $perPage)),
            ];
        });
    }

    private function resolveCanonicalType(string $type): ?string
    {
        $normalized = Str::lower(trim($type));

        foreach ($this->types() as $availableType) {
            if (Str::lower($availableType) === $normalized) {
                return $availableType;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $anime
     * @param  array<int, string>  $queryTokens
     */
    private function scoreSearchMatch(
        array $anime,
        string $rawQuery,
        string $normalizedQuery,
        bool $isAcronymCandidate,
        array $queryTokens,
    ): ?int {
        $title = Str::lower((string) ($anime['title'] ?? $anime['name'] ?? ''));
        $studio = Str::lower((string) ($anime['studio'] ?? $anime['studios'] ?? ''));
        $genres = array_map(
            static fn (mixed $genre): string => Str::lower((string) $genre),
            (array) ($anime['genres'] ?? []),
        );
        $acronym = $isAcronymCandidate ? $this->titleAcronym($title) : '';

        return match (true) {
            $title === $normalizedQuery => 0,
            Str::startsWith($title, $normalizedQuery) => 1,
            str_contains($title, $normalizedQuery) => 2,
            $isAcronymCandidate && $acronym !== '' && $acronym === $rawQuery => 2,
            $isAcronymCandidate && strlen($rawQuery) >= 3 && $acronym !== '' && Str::startsWith($acronym, $rawQuery) => 3,
            count($queryTokens) > 1 && $this->containsAllTokens($title, $queryTokens) => 4,
            $studio !== '' && str_contains($studio, $normalizedQuery) => 5,
            in_array($normalizedQuery, $genres, true) => 6,
            $this->anyGenreContains($genres, $normalizedQuery) => 7,
            default => null,
        };
    }

    /**
     * @param  array<int, array{anime: array<string, mixed>, rank: int, score: float, position: int}>  $candidates
     * @return array<int, array<string, mixed>>
     */
    private function sortAndSliceCandidates(array $candidates, int $limit): array
    {
        usort($candidates, static function (array $left, array $right): int {
            return ($left['rank'] <=> $right['rank'])
                ?: ($right['score'] <=> $left['score'])
                ?: ($left['position'] <=> $right['position']);
        });

        return array_map(
            static fn (array $candidate): array => $candidate['anime'],
            array_slice($candidates, 0, $limit),
        );
    }

    /**
     * @param  array<int, string>  $presentTypes
     * @return array<int, string>
     */
    private function orderTypes(array $presentTypes): array
    {
        $preferredOrder = ['TV', 'Movie', 'OVA', 'ONA', 'Special', 'TV Special'];
        $lookup = array_flip($presentTypes);

        $ordered = array_values(array_filter(
            $preferredOrder,
            static fn (string $type): bool => isset($lookup[$type]),
        ));

        foreach ($presentTypes as $type) {
            if (! in_array($type, $ordered, true)) {
                $ordered[] = $type;
            }
        }

        return $ordered;
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    /**
     * @return array{anime: array<int, array<string, mixed>>, idIndex: array<int, int>}
     */
    private function payload(): array
    {
        if ($this->payload !== null) {
            return $this->payload;
        }

        $cacheKey = $this->cacheKey();
        $cacheStore = (string) config('anime.cache_store', 'file');
        $cacheTtl = (int) config('anime.cache_ttl', 86400);

        return $this->payload = Cache::store($cacheStore)->remember(
            $cacheKey,
            $cacheTtl,
            fn (): array => $this->readDataset(),
        );
    }

    private function cacheKey(): string
    {
        if (! File::exists($this->dataPath)) {
            throw AnimeDataUnavailableException::missing($this->dataPath);
        }

        try {
            $fingerprint = implode('|', [
                $this->dataPath,
                File::lastModified($this->dataPath),
                File::size($this->dataPath),
            ]);
        } catch (Throwable $exception) {
            throw AnimeDataUnavailableException::invalid($this->dataPath, $exception);
        }

        return 'anime-data:v1:'.sha1($fingerprint);
    }

    /**
     * @return array{anime: array<int, array<string, mixed>>, idIndex: array<int, int>}
     */
    private function readDataset(): array
    {
        try {
            $animeList = json_decode(
                File::get($this->dataPath),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (Throwable $exception) {
            throw AnimeDataUnavailableException::invalid($this->dataPath, $exception);
        }

        if (! is_array($animeList) || ! array_is_list($animeList)) {
            throw AnimeDataUnavailableException::invalid(
                $this->dataPath,
                new UnexpectedValueException('The anime dataset must contain a JSON list.'),
            );
        }

        $idIndex = [];

        foreach ($animeList as $index => $anime) {
            if (! is_array($anime) || ! isset($anime['id']) || ! is_numeric($anime['id'])) {
                throw AnimeDataUnavailableException::invalid(
                    $this->dataPath,
                    new UnexpectedValueException("Anime record at index {$index} has no valid ID."),
                );
            }

            $idIndex[(int) $anime['id']] = $index;
        }

        return [
            'anime' => $animeList,
            'idIndex' => $idIndex,
        ];
    }

    private function titleAcronym(string $title): string
    {
        $words = preg_split('/[^a-z0-9]+/', $title, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = '';

        foreach ($words as $word) {
            $initials .= $word[0];
        }

        return $initials;
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function containsAllTokens(string $haystack, array $tokens): bool
    {
        foreach ($tokens as $token) {
            if (! str_contains($haystack, $token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $genres
     */
    private function anyGenreContains(array $genres, string $needle): bool
    {
        foreach ($genres as $genre) {
            if (str_contains($genre, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeFranchisePrefix(string $title): string
    {
        $lower = Str::lower(trim($title));
        $prefix = preg_split('/\s*[:\-–—]\s*/u', $lower, 2)[0] ?? $lower;
        $base = strlen($prefix) >= 4 ? $prefix : $lower;
        $cleaned = preg_replace('/\b(\d+(st|nd|rd|th)\s+season|season\s+\d+|final\s+season|part\s+\d+|movie|ova|ona|special)\b/i', ' ', $base) ?? $base;
        $cleaned = preg_replace('/[^a-z0-9\s]/', ' ', $cleaned) ?? $cleaned;

        return trim((string) preg_replace('/\s+/', ' ', $cleaned));
    }

    private function matchesFranchisePrefix(string $candidateTitle, string $excludedPrefix): bool
    {
        if (strlen($excludedPrefix) < 5) {
            return false;
        }

        $candidateNormalized = trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9\s]/', ' ', Str::lower($candidateTitle)) ?? ''));

        return $candidateNormalized === $excludedPrefix
            || Str::startsWith($candidateNormalized, $excludedPrefix.' ')
            || str_contains(' '.$candidateNormalized.' ', ' '.$excludedPrefix.' ');
    }
}
