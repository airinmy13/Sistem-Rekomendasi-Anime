<?php

namespace App\Http\Controllers;

use App\Repositories\AnimeDataRepository;
use App\Repositories\DataMiningRepository;
use App\Support\ExternalUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DataMiningController extends Controller
{
    public function __construct(
        private DataMiningRepository $dataMining,
        private AnimeDataRepository $animeData,
    ) {}

    /**
     * Display the Data Mining algorithm comparison dashboard.
     */
    public function index(): View
    {
        $benchmark = $this->dataMining->benchmark();
        $presetIds = [16498, 20, 52991, 9253, 1535];
        $presets = [];

        foreach ($presetIds as $id) {
            $anime = $this->animeData->find($id);

            if ($anime !== null) {
                $presets[] = [
                    'id' => (int) $anime['id'],
                    'title' => (string) ($anime['title'] ?? $anime['name'] ?? ''),
                ];
            }
        }

        $defaultId = $presets[0]['id'] ?? ($this->animeData->top(1)[0]['id'] ?? null);
        $initialComparison = $defaultId !== null
            ? $this->sanitizeComparison($this->dataMining->compareForAnime((int) $defaultId))
            : null;

        return view('data-mining', [
            'benchmark' => $benchmark,
            'presets' => $presets,
            'initialComparison' => $initialComparison,
        ]);
    }

    /**
     * Return side-by-side 4-algorithm recommendations for a given anime ID.
     */
    public function compare(int $id): JsonResponse
    {
        $comparison = $this->dataMining->compareForAnime($id);

        if ($comparison === null) {
            return response()->json([
                'message' => 'Anime not found in local dataset',
            ], 404);
        }

        return response()->json($this->sanitizeComparison($comparison));
    }

    /**
     * @param  array<string, mixed>|null  $comparison
     * @return array<string, mixed>|null
     */
    private function sanitizeComparison(?array $comparison): ?array
    {
        if ($comparison === null) {
            return null;
        }

        $comparison['source'] = $this->sanitizeAnime($comparison['source']);

        foreach ($comparison['algorithms'] as $algoKey => $algoData) {
            $comparison['algorithms'][$algoKey]['recommendations'] = array_map(
                fn (array $item): array => $this->sanitizeAnime($item),
                $algoData['recommendations'],
            );
        }

        return $comparison;
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>
     */
    private function sanitizeAnime(array $anime): array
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
