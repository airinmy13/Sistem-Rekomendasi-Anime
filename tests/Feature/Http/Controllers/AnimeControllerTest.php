<?php

namespace Tests\Feature\Http\Controllers;

use App\Exceptions\AnimeDataUnavailableException;
use App\Repositories\AnimeDataRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_index_renders_the_recommendation_page_with_initial_anime_data(): void
    {
        $response = $this->get(route('anime.index'));

        $response
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertViewHas('topAnime', fn (array $anime): bool => count($anime) === 24
                && ! array_key_exists('recommendations', $anime[0]))
            ->assertViewHas('availableGenres', fn (array $genres): bool => in_array('Action', $genres, true)
                && ! in_array('Erotica', $genres, true))
            ->assertViewHas('availableTypes', fn (array $types): bool => in_array('TV', $types, true)
                && in_array('Movie', $types, true))
            ->assertViewHas('totalCount', 5000);
    }

    public function test_index_safely_serializes_anime_data_into_javascript(): void
    {
        $dangerousTitle = '</script><script>alert("xss")</script>';
        $this->mock(AnimeDataRepository::class, function (MockInterface $mock) use ($dangerousTitle): void {
            $dangerousAnime = [
                'id' => 1,
                'title' => $dangerousTitle,
                'genres' => ['Action'],
                'score' => 8,
                'image' => 'javascript:alert(1)',
                'anime_planet_url' => 'https://evil.example/anime',
                'samehadaku_url' => 'https://v2.samehadaku.how.evil.example/',
                'trailer' => 'http://www.youtube.com/watch?v=unsafe',
            ];
            $mock->shouldReceive('top')->once()->with(24)->andReturn([$dangerousAnime]);
            $mock->shouldReceive('paginate')->once()->with(null, 'score', 1, 16)->andReturn([
                'data' => [$dangerousAnime],
                'currentPage' => 1,
                'perPage' => 16,
                'total' => 1,
                'lastPage' => 1,
            ]);
            $mock->shouldReceive('genres')->once()->andReturn(['Action']);
            $mock->shouldReceive('types')->once()->andReturn(['TV']);
            $mock->shouldReceive('count')->once()->andReturn(1);
        });

        $response = $this->get(route('anime.index'));

        $response
            ->assertOk()
            ->assertViewHas('topAnime', fn (array $anime): bool => $anime[0]['image'] === ''
                && $anime[0]['anime_planet_url'] === ''
                && $anime[0]['samehadaku_url'] === ''
                && $anime[0]['trailer'] === '')
            ->assertDontSee($dangerousTitle, false)
            ->assertSee('\\u003C', false);
    }

    public function test_index_exposes_accessible_search_results_and_dialog_controls(): void
    {
        $response = $this->get(route('anime.index'));

        $response
            ->assertOk()
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('aria-controls="autocomplete-dropdown"')
            ->assertSeeHtml('role="listbox"')
            ->assertSeeHtml('role="dialog"')
            ->assertSeeHtml('aria-modal="true"')
            ->assertSeeHtml('aria-live="polite"')
            ->assertSeeHtml('aria-label="Tutup detail anime"')
            ->assertDontSee('cdn.tailwindcss.com', false);
    }

    public function test_index_renders_json_bootstrap_data_without_inline_event_handlers(): void
    {
        $response = $this->get(route('anime.index'));

        $response
            ->assertOk()
            ->assertSeeHtml('id="anime-bootstrap"')
            ->assertSeeHtml('type="application/json"')
            ->assertDontSee('onclick=', false);

        $matched = preg_match(
            '/<script id="anime-bootstrap" type="application\/json">(?<json>.*?)<\/script>/s',
            $response->getContent(),
            $matches,
        );
        $this->assertSame(1, $matched);

        $bootstrap = json_decode($matches['json'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(route('anime.search', absolute: false), $bootstrap['routes']['search']);
        $this->assertSame(route('anime.external-search', absolute: false), $bootstrap['routes']['externalSearch']);
        $this->assertSame(
            route('anime.recommendations.by-genres', absolute: false),
            $bootstrap['routes']['recommendationsByGenres'],
        );
        $this->assertCount(16, $bootstrap['initialBrowse']['data']);
    }

    public function test_search_returns_an_empty_array_when_query_is_empty(): void
    {
        $response = $this->getJson(route('anime.search'));

        $response
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_search_returns_matching_anime_for_a_valid_query(): void
    {
        $response = $this->getJson(route('anime.search', ['q' => 'Attack on Titan']));

        $response
            ->assertOk()
            ->assertJsonPath('0.id', 16498)
            ->assertJsonPath('0.title', 'Attack on Titan')
            ->assertJsonPath('0.dataSource', 'local')
            ->assertJsonStructure([
                '*' => ['id', 'title', 'genres', 'score'],
            ])
            ->assertJsonMissingPath('0.recommendations');
    }

    public function test_search_returns_422_when_query_exceeds_100_characters(): void
    {
        $response = $this->getJson(route('anime.search', [
            'q' => str_repeat('a', 101),
        ]));

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q'])
            ->assertJsonPath('message', 'The q field must not be greater than 100 characters.');
    }

    public function test_search_returns_422_when_query_is_not_a_string(): void
    {
        $response = $this->getJson(route('anime.search', [
            'q' => ['Action'],
        ]));

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q'])
            ->assertJsonPath('message', 'The q field must be a string.');
    }

    public function test_recommendations_returns_precomputed_matches_for_a_valid_anime(): void
    {
        $response = $this->getJson(route('anime.recommendations', ['id' => 16498]));

        $response
            ->assertOk()
            ->assertJsonPath('strategy', 'cosine_similarity')
            ->assertJsonPath('source.id', 16498)
            ->assertJsonPath('source.title', 'Attack on Titan')
            ->assertJsonPath('source.dataSource', 'local')
            ->assertJsonPath('recommendations.0.dataSource', 'local')
            ->assertJsonCount(12, 'recommendations')
            ->assertJsonStructure([
                'strategy',
                'source' => ['id', 'title'],
                'recommendations' => [
                    '*' => ['id', 'title', 'matchScore'],
                ],
            ])
            ->assertJsonMissingPaths([
                'source.recommendations',
                'recommendations.0.recommendations',
            ]);

        $recommendedIds = array_column($response->json('recommendations'), 'id');
        $this->assertNotContains(16498, $recommendedIds);
    }

    public function test_search_supports_custom_limit_for_full_search_results(): void
    {
        $response = $this->getJson(route('anime.search', ['q' => 'Naruto', 'limit' => 24]));

        $response
            ->assertOk()
            ->assertJsonPath('0.id', 20)
            ->assertJsonPath('0.title', 'Naruto');

        $this->assertGreaterThan(8, count($response->json()));
    }

    public function test_search_resolves_popular_anime_abbreviations_and_romaji_aliases(): void
    {
        $this->getJson(route('anime.search', ['q' => 'aot', 'limit' => 24]))
            ->assertOk()
            ->assertJsonPath('0.id', 16498)
            ->assertJsonPath('0.title', 'Attack on Titan');

        $this->getJson(route('anime.search', ['q' => 'shingeki no kyojin']))
            ->assertOk()
            ->assertJsonPath('0.id', 16498)
            ->assertJsonPath('0.title', 'Attack on Titan');
    }

    public function test_search_returns_422_when_limit_exceeds_maximum(): void
    {
        $response = $this->getJson(route('anime.search', ['q' => 'Naruto', 'limit' => 49]));

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['limit']);
    }

    public function test_recommendations_by_genres_returns_matches_across_local_dataset(): void
    {
        $response = $this->getJson(route('anime.recommendations.by-genres', [
            'genres' => 'Action, Adventure, Fantasy',
            'exclude_id' => 20,
            'exclude_title' => 'Naruto',
            'limit' => 6,
        ]));

        $response
            ->assertOk()
            ->assertJsonPath('strategy', 'genre_fallback')
            ->assertJsonCount(6, 'recommendations')
            ->assertJsonStructure([
                'strategy',
                'recommendations' => [
                    '*' => ['id', 'title', 'genreMatchScore', 'dataSource'],
                ],
            ]);

        $ids = array_column($response->json('recommendations'), 'id');
        $this->assertNotContains(20, $ids);
    }

    public function test_recommendations_by_genres_validates_required_genres(): void
    {
        $response = $this->getJson(route('anime.recommendations.by-genres'));

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['genres']);
    }

    public function test_browse_returns_paginated_anime_from_the_full_dataset(): void
    {
        $response = $this->getJson(route('anime.browse', [
            'genre' => 'Action',
            'sort' => 'score',
            'page' => 2,
            'per_page' => 4,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 4)
            ->assertJsonPath('data.0.dataSource', 'local')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'title', 'genres', 'score', 'dataSource'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonMissingPath('data.0.recommendations');
    }

    public function test_browse_supports_type_filtering_and_newest_sorting(): void
    {
        $response = $this->getJson(route('anime.browse', [
            'type' => 'Movie',
            'sort' => 'newest',
            'per_page' => 6,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(6, 'data');

        $items = $response->json('data');

        foreach ($items as $item) {
            $this->assertSame('Movie', $item['type']);
        }

        $years = array_column($items, 'year');
        $sortedYears = $years;
        rsort($sortedYears);
        $this->assertSame($sortedYears, $years);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('invalidBrowseParameters')]
    public function test_browse_returns_422_when_parameters_are_invalid(
        array $parameters,
        string $field,
        string $message,
    ): void {
        $response = $this->getJson(route('anime.browse', $parameters));

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field])
            ->assertJsonPath('message', $message);
    }

    public function test_random_returns_an_anime_from_the_full_local_dataset(): void
    {
        $response = $this->getJson(route('anime.random'));

        $response
            ->assertOk()
            ->assertJsonPath('dataSource', 'local')
            ->assertJsonStructure(['id', 'title', 'genres', 'score', 'dataSource'])
            ->assertJsonMissingPath('recommendations');
    }

    public function test_random_returns_404_when_local_dataset_is_empty(): void
    {
        $this->mock(AnimeDataRepository::class, function (MockInterface $mock): void {
            $mock->shouldReceive('random')->once()->andReturnNull();
        });

        $response = $this->getJson(route('anime.random'));

        $response
            ->assertNotFound()
            ->assertExactJson(['message' => 'No anime available in local dataset']);
    }

    public function test_recommendations_returns_404_when_anime_is_not_in_the_dataset(): void
    {
        $response = $this->getJson(route('anime.recommendations', ['id' => 999999999]));

        $response
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'Anime not found in local dataset',
            ]);
    }

    public function test_recommendations_returns_404_when_id_is_not_numeric(): void
    {
        $response = $this->getJson('/api/anime/not-a-number/recommendations');

        $response->assertNotFound();
    }

    public function test_search_returns_429_when_rate_limit_is_exceeded(): void
    {
        RateLimiter::for('anime-search', function (Request $request): Limit {
            return Limit::perMinute(1)->by($request->ip());
        });

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->getJson(route('anime.search'))
            ->assertOk();

        $this->getJson(route('anime.search'))
            ->assertTooManyRequests();
    }

    public function test_recommendations_returns_429_when_rate_limit_is_exceeded(): void
    {
        RateLimiter::for('anime-recommendations', function (Request $request): Limit {
            return Limit::perMinute(1)->by($request->ip());
        });

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11'])
            ->getJson(route('anime.recommendations', ['id' => 16498]))
            ->assertOk();

        $this->getJson(route('anime.recommendations', ['id' => 16498]))
            ->assertTooManyRequests();
    }

    public function test_search_returns_503_and_reports_when_dataset_is_missing(): void
    {
        Exceptions::fake([AnimeDataUnavailableException::class]);
        File::shouldReceive('exists')->once()->andReturnFalse();

        $response = $this->getJson(route('anime.search', ['q' => 'Attack on Titan']));

        $response
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'Anime data is temporarily unavailable.',
            ]);
        Exceptions::assertReported(AnimeDataUnavailableException::class);
    }

    public function test_search_returns_503_and_reports_when_dataset_contains_invalid_json(): void
    {
        Exceptions::fake([AnimeDataUnavailableException::class]);
        File::shouldReceive('exists')->once()->andReturnTrue();
        File::shouldReceive('lastModified')->once()->andReturn(1234567890);
        File::shouldReceive('size')->once()->andReturn(8);
        File::shouldReceive('get')->once()->andReturn('{invalid');

        $response = $this->getJson(route('anime.search', ['q' => 'Attack on Titan']));

        $response
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'Anime data is temporarily unavailable.',
            ]);
        Exceptions::assertReported(AnimeDataUnavailableException::class);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidBrowseParameters(): array
    {
        return [
            'genre exceeds maximum length' => [
                ['genre' => str_repeat('a', 51)],
                'genre',
                'The genre field must not be greater than 50 characters.',
            ],
            'page is below minimum' => [
                ['page' => 0],
                'page',
                'The page field must be at least 1.',
            ],
            'per page is below minimum' => [
                ['per_page' => 0],
                'per_page',
                'The per page field must be at least 1.',
            ],
            'per page exceeds maximum' => [
                ['per_page' => 25],
                'per_page',
                'The per page field must not be greater than 24.',
            ],
            'sort is unknown' => [
                ['sort' => 'unknown'],
                'sort',
                'The selected sort is invalid.',
            ],
        ];
    }
}
