<?php

namespace App\Support;

final class ExternalUrl
{
    /**
     * Return an HTTPS URL only when its host is explicitly allowed.
     *
     * @param  array<int, string>  $allowedHosts
     */
    public static function allow(?string $url, array $allowedHosts): ?string
    {
        if ($url === null) {
            return null;
        }

        $url = trim($url);

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || ! isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)
        ) {
            return null;
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $normalizedAllowedHosts = array_map(
            static fn (string $allowedHost): string => strtolower(rtrim($allowedHost, '.')),
            $allowedHosts,
        );

        return in_array($host, $normalizedAllowedHosts, true) ? $url : null;
    }

    public static function animePlanetSearch(string $title): string
    {
        $base = rtrim((string) config('anime.external_links.anime_planet_search', 'https://www.anime-planet.com/anime/all'), '?');

        return $base.'?'.http_build_query(['name' => trim($title)], encoding_type: PHP_QUERY_RFC3986);
    }

    public static function samehadakuSearch(string $title): string
    {
        $base = rtrim((string) config('anime.external_links.samehadaku_search', 'https://v2.samehadaku.how/'), '?');
        $cleanTitle = trim((string) preg_replace('/[:!?\"]/', '', $title));

        return $base.'?'.http_build_query(['s' => $cleanTitle], encoding_type: PHP_QUERY_RFC3986);
    }
}
