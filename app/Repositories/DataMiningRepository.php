<?php

namespace App\Repositories;

use App\Exceptions\AnimeDataUnavailableException;
use App\Models\Anime;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class DataMiningRepository
{
    public function __construct(private AnimeDataRepository $animeData) {}

    /**
     * Load the precomputed 4-algorithm evaluation summary & EDA profile.
     *
     * @return array<string, mixed>
     */
    public function benchmark(): array
    {
        $path = (string) config('anime.benchmark_path');

        if (! File::exists($path)) {
            throw AnimeDataUnavailableException::missing($path);
        }

        $cacheStore = (string) config('anime.cache_store', 'file');
        $cacheTtl = (int) config('anime.cache_ttl', 86400);
        $fingerprint = sha1($path.'|'.File::lastModified($path).'|'.File::size($path));

        return Cache::store($cacheStore)->remember(
            "datamining-benchmark:v1:{$fingerprint}",
            $cacheTtl,
            function () use ($path): array {
                try {
                    $decoded = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
                } catch (Throwable $exception) {
                    throw AnimeDataUnavailableException::invalid($path, $exception);
                }

                if (! is_array($decoded)) {
                    throw AnimeDataUnavailableException::invalid($path, new \UnexpectedValueException('Invalid benchmark JSON.'));
                }

                return $decoded;
            },
        );
    }

    /**
     * Compare Top-K recommendations across all 4 algorithms for a specific anime ID.
     *
     * @return array{
     *     source: array<string, mixed>,
     *     algorithms: array<string, array{
     *         recommendations: array<int, array<string, mixed>>,
     *         stats: array{avg_similarity: float, avg_score: float, avg_genre_overlap: float}
     *     }>,
     *     consensus: array<int, array{id: int, title: string, score: float, count: int, algorithms: array<int, string>}>
     * }|null
     */
    public function compareForAnime(int $animeId, int $limit = 8): ?array
    {
        $cosineResult = $this->animeData->recommendationsFor($animeId);

        if ($cosineResult === null) {
            return null;
        }

        $source = $cosineResult['source'];
        $sourceGenres = array_map(
            static fn (mixed $g): string => Str::lower(trim((string) $g)),
            (array) ($source['genres'] ?? []),
        );

        $perAlgorithm = [
            'tfidf_cosine' => array_slice($cosineResult['recommendations'], 0, $limit),
        ];

        $otherAlgorithms = $this->loadComparisonRecommendations($animeId, $limit);

        foreach (['knn_euclidean', 'lsa_svd', 'jaccard_genre'] as $algoKey) {
            $perAlgorithm[$algoKey] = $otherAlgorithms[$algoKey] ?? [];
        }

        $voteMap = [];

        foreach ($perAlgorithm as $algoKey => $items) {
            foreach ($items as $item) {
                $itemId = (int) $item['id'];

                if (! isset($voteMap[$itemId])) {
                    $voteMap[$itemId] = [
                        'id' => $itemId,
                        'title' => (string) ($item['title'] ?? $item['name'] ?? ''),
                        'score' => (float) ($item['score'] ?? 0),
                        'algorithms' => [],
                    ];
                }

                $voteMap[$itemId]['algorithms'][] = $algoKey;
            }
        }

        $consensus = array_values(array_filter(
            array_map(static function (array $entry): array {
                $entry['count'] = count($entry['algorithms']);

                return $entry;
            }, $voteMap),
            static fn (array $entry): bool => $entry['count'] >= 2,
        ));

        usort($consensus, static function (array $left, array $right): int {
            return ($right['count'] <=> $left['count'])
                ?: ($right['score'] <=> $left['score'])
                ?: ($left['id'] <=> $right['id']);
        });

        $consensusIds = array_flip(array_column($consensus, 'id'));
        $formattedAlgorithms = [];

        foreach ($perAlgorithm as $algoKey => $items) {
            $simSum = 0.0;
            $scoreSum = 0.0;
            $overlapSum = 0.0;
            $enrichedItems = [];

            foreach ($items as $item) {
                $itemGenres = array_map(
                    static fn (mixed $g): string => Str::lower(trim((string) $g)),
                    (array) ($item['genres'] ?? []),
                );
                $shared = count(array_intersect($sourceGenres, $itemGenres));
                $union = count(array_unique(array_merge($sourceGenres, $itemGenres)));
                $genreOverlap = $union > 0 ? round(($shared / $union) * 100, 1) : 0.0;

                $sim = (float) ($item['matchScore'] ?? 0);
                $score = (float) ($item['score'] ?? 0);

                $simSum += $sim;
                $scoreSum += $score;
                $overlapSum += $genreOverlap;

                $item['genreOverlap'] = $genreOverlap;
                $item['consensusCount'] = isset($consensusIds[(int) $item['id']])
                    ? count($voteMap[(int) $item['id']]['algorithms'])
                    : 1;
                $enrichedItems[] = $item;
            }

            $count = count($enrichedItems);
            $formattedAlgorithms[$algoKey] = [
                'recommendations' => $enrichedItems,
                'stats' => [
                    'avg_similarity' => $count > 0 ? round($simSum / $count, 1) : 0.0,
                    'avg_score' => $count > 0 ? round($scoreSum / $count, 2) : 0.0,
                    'avg_genre_overlap' => $count > 0 ? round($overlapSum / $count, 1) : 0.0,
                ],
            ];
        }

        return [
            'source' => $source,
            'algorithms' => $formattedAlgorithms,
            'consensus' => array_slice($consensus, 0, 10),
        ];
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function loadComparisonRecommendations(int $animeId, int $limit): array
    {
        if ((string) config('anime.driver', 'database') === 'database') {
            $rows = DB::table('algorithm_recommendations')
                ->where('anime_id', $animeId)
                ->where('position', '<=', $limit)
                ->orderBy('algorithm')
                ->orderBy('position')
                ->get(['algorithm', 'recommended_anime_id', 'similarity_score']);

            if ($rows->isEmpty()) {
                return $this->loadComparisonFromJson($animeId, $limit);
            }

            $recIds = $rows->pluck('recommended_anime_id')->unique()->map(static fn (mixed $id): int => (int) $id)->all();
            $modelsById = Anime::query()
                ->with('genres:id,name')
                ->whereIn('id', $recIds)
                ->get()
                ->keyBy('id');

            $grouped = [];

            foreach ($rows as $row) {
                $model = $modelsById->get((int) $row->recommended_anime_id);

                if (! $model instanceof Anime) {
                    continue;
                }

                $item = $model->toDatasetArray();
                $item['matchScore'] = round((float) $row->similarity_score, 1);
                $grouped[(string) $row->algorithm][] = $item;
            }

            return $grouped;
        }

        return $this->loadComparisonFromJson($animeId, $limit);
    }

    /**
     * Extract only the requested anime's recommendations from the JSON artifact without
     * decoding all 120,000 entries into PHP memory at once.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function loadComparisonFromJson(int $animeId, int $limit): array
    {
        $path = (string) config('anime.algorithm_recommendations_path');

        if (! File::exists($path)) {
            return [
                'knn_euclidean' => [],
                'lsa_svd' => [],
                'jaccard_genre' => [],
            ];
        }

        $raw = File::get($path);
        $algorithms = ['knn_euclidean', 'lsa_svd', 'jaccard_genre'];
        $sectionOffsets = [];

        foreach ($algorithms as $algoKey) {
            $pos = strpos($raw, "\"{$algoKey}\"");

            if ($pos !== false) {
                $sectionOffsets[$algoKey] = $pos;
            }
        }

        asort($sectionOffsets);
        $orderedKeys = array_keys($sectionOffsets);
        $grouped = [];

        foreach ($orderedKeys as $idx => $algoKey) {
            $start = $sectionOffsets[$algoKey];
            $end = isset($orderedKeys[$idx + 1]) ? $sectionOffsets[$orderedKeys[$idx + 1]] : strlen($raw);
            $rawRecs = $this->extractAnimeRecsFromSlice($raw, $start, $end, $animeId);
            $items = [];

            foreach (array_slice($rawRecs, 0, $limit) as $rec) {
                $recId = isset($rec['id']) ? (int) $rec['id'] : null;

                if ($recId !== null && ($anime = $this->animeData->find($recId)) !== null) {
                    unset($anime['recommendations']);
                    $anime['matchScore'] = round((float) ($rec['match'] ?? 0), 1);
                    $items[] = $anime;
                }
            }

            $grouped[$algoKey] = $items;
        }

        foreach ($algorithms as $algoKey) {
            $grouped[$algoKey] ??= [];
        }

        return $grouped;
    }

    /**
     * @return array<int, array{id?: int, match?: float}>
     */
    private function extractAnimeRecsFromSlice(string $raw, int $sectionStart, int $sectionEnd, int $animeId): array
    {
        $needle = "\"{$animeId}\":";
        $keyPos = strpos($raw, $needle, $sectionStart);

        if ($keyPos === false || $keyPos >= $sectionEnd) {
            return [];
        }

        $arrayStart = strpos($raw, '[', $keyPos + strlen($needle));

        if ($arrayStart === false || $arrayStart >= $sectionEnd) {
            return [];
        }

        $arrayEnd = strpos($raw, ']', $arrayStart);

        if ($arrayEnd === false || $arrayEnd >= $sectionEnd) {
            return [];
        }

        try {
            $decoded = json_decode(
                substr($raw, $arrayStart, $arrayEnd - $arrayStart + 1),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }
}
