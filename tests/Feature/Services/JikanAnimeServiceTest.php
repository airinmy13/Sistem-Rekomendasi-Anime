<?php

namespace Tests\Feature\Services;

use App\Exceptions\JikanUnavailableException;
use App\Services\JikanAnimeService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JikanAnimeServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'services.jikan.base_url' => 'https://api.jikan.moe/v4',
            'services.jikan.connect_timeout' => 1,
            'services.jikan.timeout' => 2,
            'services.jikan.retries' => 1,
            'services.jikan.retry_delay' => 0,
            'services.jikan.cache_store' => 'array',
            'services.jikan.cache_ttl' => 3600,
            'services.jikan.allowed_image_hosts' => ['cdn.myanimelist.net'],
        ]);
        Cache::store('array')->clear();
        Http::preventStrayRequests();
    }

    public function test_it_maps_a_successful_jikan_response_to_a_safe_client_payload(): void
    {
        Http::fake([
            'api.jikan.moe/*' => Http::response([
                'data' => [[
                    'mal_id' => 5114,
                    'title' => 'Fullmetal Alchemist: Brotherhood',
                    'title_english' => 'Fullmetal Alchemist: Brotherhood',
                    'year' => 2009,
                    'score' => 9.1,
                    'episodes' => 64,
                    'studios' => [['name' => 'Bones']],
                    'genres' => [
                        ['name' => 'Action'],
                        ['name' => 'Adventure'],
                        ['name' => 'Drama'],
                        ['name' => 'Fantasy'],
                    ],
                    'images' => [
                        'jpg' => [
                            'large_image_url' => 'https://cdn.myanimelist.net/images/anime/1208/94745l.jpg',
                        ],
                    ],
                    'trailer' => [
                        'url' => 'https://www.youtube.com/watch?v=testTrailer',
                    ],
                    'synopsis' => 'Two brothers search for the Philosopher Stone.',
                ]],
            ]),
        ]);

        $result = app(JikanAnimeService::class)->search('  FULLMETAL  ');

        $this->assertCount(1, $result);
        $this->assertSame(5114, $result[0]['id']);
        $this->assertSame('Fullmetal Alchemist: Brotherhood', $result[0]['title']);
        $this->assertSame(2009, $result[0]['year']);
        $this->assertSame(9.1, $result[0]['score']);
        $this->assertSame('Bones', $result[0]['studio']);
        $this->assertSame('64 Episode', $result[0]['episodes']);
        $this->assertSame(['Action', 'Adventure', 'Drama'], $result[0]['genres']);
        $this->assertSame('https://cdn.myanimelist.net/images/anime/1208/94745l.jpg', $result[0]['image']);
        $this->assertSame('https://www.youtube.com/watch?v=testTrailer', $result[0]['trailer']);
        $this->assertSame('jikan', $result[0]['dataSource']);
        $this->assertStringContainsString('Fullmetal%20Alchemist%3A%20Brotherhood', $result[0]['anime_planet_url']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.jikan.moe/v4/anime?q=fullmetal&limit=8&sfw=true');
    }

    public function test_it_rejects_an_external_image_from_an_unapproved_host(): void
    {
        Http::fake([
            'api.jikan.moe/*' => Http::response([
                'data' => [[
                    'mal_id' => 1,
                    'title' => 'Unsafe Image Anime',
                    'images' => ['jpg' => [
                        'large_image_url' => 'https://evil.example/tracker.jpg',
                        'image_url' => 'javascript:alert(1)',
                    ]],
                ]],
            ]),
        ]);

        $result = app(JikanAnimeService::class)->search('unsafe image');

        $this->assertSame('', $result[0]['image']);
    }

    public function test_it_caches_successful_search_results(): void
    {
        Http::fake([
            'api.jikan.moe/*' => Http::response([
                'data' => [['mal_id' => 20, 'title' => 'Naruto']],
            ]),
        ]);

        $firstResult = app(JikanAnimeService::class)->search('Naruto');
        $secondResult = app(JikanAnimeService::class)->search(' naruto ');

        $this->assertSame($firstResult, $secondResult);
        Http::assertSentCount(1);
    }

    public function test_it_retries_a_transient_server_error(): void
    {
        config()->set('services.jikan.retries', 2);
        Http::fake([
            'api.jikan.moe/*' => Http::sequence()
                ->pushStatus(500)
                ->push(['data' => [['mal_id' => 21, 'title' => 'One Piece']]]),
        ]);

        $result = app(JikanAnimeService::class)->search('One Piece');

        $this->assertSame(21, $result[0]['id']);
        Http::assertSentCount(2);
    }

    public function test_it_does_not_retry_a_non_transient_client_error(): void
    {
        config()->set('services.jikan.retries', 3);
        Http::fake([
            'api.jikan.moe/*' => Http::response(['message' => 'Not found'], 404),
        ]);

        try {
            app(JikanAnimeService::class)->search('Missing');
            $this->fail('Expected the external service exception to be thrown.');
        } catch (JikanUnavailableException) {
            Http::assertSentCount(1);
        }
    }

    public function test_it_wraps_an_invalid_jikan_payload_as_an_unavailable_service_error(): void
    {
        Http::fake([
            'api.jikan.moe/*' => Http::response(['unexpected' => []]),
        ]);

        $this->expectException(JikanUnavailableException::class);

        app(JikanAnimeService::class)->search('Invalid payload');
    }
}
