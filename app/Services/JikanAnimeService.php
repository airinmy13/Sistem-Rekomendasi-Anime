<?php

namespace App\Services;

use App\Exceptions\JikanUnavailableException;
use App\Support\ExternalUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;
use UnexpectedValueException;

class JikanAnimeService
{
    /**
     * Search anime through Jikan and return a client-safe payload.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws JikanUnavailableException
     */
    public function search(string $query, int $limit = 8): array
    {
        $normalizedQuery = Str::lower(trim($query));
        $limit = max(1, min($limit, 25));
        $cacheKey = 'jikan-anime-search:v1:'.sha1($normalizedQuery.'|'.$limit);
        $cacheStore = Cache::store((string) config('services.jikan.cache_store'));
        $cacheTtl = (int) config('services.jikan.cache_ttl');

        try {
            $cached = $cacheStore->get($cacheKey);

            if (is_array($cached)) {
                return $cached;
            }

            $results = $this->request($normalizedQuery, $limit);
            $ttl = $results === [] ? min($cacheTtl, 300) : $cacheTtl;
            $cacheStore->put($cacheKey, $results, $ttl);

            return $results;
        } catch (Throwable $exception) {
            throw JikanUnavailableException::fromThrowable($exception);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function request(string $query, int $limit): array
    {
        $response = Http::baseUrl(rtrim((string) config('services.jikan.base_url'), '/'))
            ->acceptJson()
            ->connectTimeout((float) config('services.jikan.connect_timeout'))
            ->timeout((float) config('services.jikan.timeout'))
            ->retry(
                max(1, (int) config('services.jikan.retries')),
                max(0, (int) config('services.jikan.retry_delay')),
                function (Throwable $exception): bool {
                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    return $exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->status() === 429);
                },
            )
            ->get('/anime', [
                'q' => $query,
                'limit' => $limit,
                'sfw' => 'true',
            ])
            ->throw();

        $payload = $response->json();

        if (! is_array($payload) || ! isset($payload['data']) || ! is_array($payload['data'])) {
            throw new UnexpectedValueException('Jikan returned an invalid response payload.');
        }

        $anime = [];

        foreach (array_slice($payload['data'], 0, $limit) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $mappedAnime = $this->mapAnime($item);

            if ($mappedAnime !== null) {
                $anime[] = $mappedAnime;
            }
        }

        return $anime;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function mapAnime(array $item): ?array
    {
        $id = filter_var($item['mal_id'] ?? null, FILTER_VALIDATE_INT);
        $title = $this->firstNonEmptyString($item['title_english'] ?? null, $item['title'] ?? null);

        if ($id === false || $id === null || $title === null) {
            return null;
        }

        $image = $this->firstAllowedUrl(
            [
                $item['images']['jpg']['large_image_url'] ?? null,
                $item['images']['jpg']['image_url'] ?? null,
            ],
            (array) config('services.jikan.allowed_image_hosts', []),
        );
        $genres = array_values(array_filter(array_map(
            static fn (mixed $genre): ?string => is_array($genre) && is_string($genre['name'] ?? null)
                ? trim($genre['name'])
                : null,
            array_slice(is_array($item['genres'] ?? null) ? $item['genres'] : [], 0, 3),
        )));
        $episodes = filter_var($item['episodes'] ?? null, FILTER_VALIDATE_INT);
        $trailer = ExternalUrl::allow(
            is_string($item['trailer']['url'] ?? null) ? $item['trailer']['url'] : null,
            (array) config('anime.external_url_hosts.trailer', []),
        );

        return [
            'id' => $id,
            'title' => $title,
            'name' => $title,
            'year' => $this->year($item),
            'type' => $this->firstNonEmptyString($item['type'] ?? null) ?? 'Anime',
            'score' => is_numeric($item['score'] ?? null) ? (float) $item['score'] : null,
            'studio' => $this->firstNonEmptyString($item['studios'][0]['name'] ?? null) ?? 'Studio Jepang',
            'episodes' => $episodes !== false && $episodes !== null
                ? $episodes.' Episode'
                : 'Ongoing / Movie',
            'genres' => $genres,
            'image' => $image ?? '',
            'trailer' => $trailer ?? '',
            'synopsis' => $this->firstNonEmptyString($item['synopsis'] ?? null)
                ?? 'Sinopsis tidak tersedia untuk judul ini.',
            'anime_planet_url' => ExternalUrl::animePlanetSearch($title),
            'samehadaku_url' => ExternalUrl::samehadakuSearch($title),
            'dataSource' => 'jikan',
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function year(array $item): ?int
    {
        $year = $item['year'] ?? $item['aired']['prop']['from']['year'] ?? null;

        return is_numeric($year) ? (int) $year : null;
    }

    private function firstNonEmptyString(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $urls
     * @param  array<int, string>  $allowedHosts
     */
    private function firstAllowedUrl(array $urls, array $allowedHosts): ?string
    {
        foreach ($urls as $url) {
            $allowedUrl = ExternalUrl::allow(is_string($url) ? $url : null, $allowedHosts);

            if ($allowedUrl !== null) {
                return $allowedUrl;
            }
        }

        return null;
    }
}
