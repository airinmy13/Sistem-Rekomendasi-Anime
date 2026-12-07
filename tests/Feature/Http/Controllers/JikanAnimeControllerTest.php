<?php

namespace Tests\Feature\Http\Controllers;

use App\Exceptions\JikanUnavailableException;
use App\Services\JikanAnimeService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\RateLimiter;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class JikanAnimeControllerTest extends TestCase
{
    public function test_external_search_returns_results_from_the_jikan_service(): void
    {
        $this->mock(JikanAnimeService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')->once()->with('Frieren')->andReturn([[
                'id' => 52991,
                'title' => 'Frieren: Beyond Journey’s End',
                'dataSource' => 'jikan',
            ]]);
        });

        $response = $this->getJson(route('anime.external-search', ['q' => ' Frieren ']));

        $response
            ->assertOk()
            ->assertJsonPath('data.0.id', 52991)
            ->assertJsonPath('data.0.dataSource', 'jikan')
            ->assertJsonPath('meta.source', 'jikan')
            ->assertJsonPath('meta.count', 1);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('invalidQueries')]
    public function test_external_search_validates_its_query(array $parameters, string $message): void
    {
        $response = $this->getJson(route('anime.external-search', $parameters));

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q'])
            ->assertJsonPath('message', $message);
    }

    public function test_external_search_returns_503_and_reports_when_jikan_is_unavailable(): void
    {
        Exceptions::fake([JikanUnavailableException::class]);
        $exception = JikanUnavailableException::fromThrowable(new RuntimeException('Connection failed.'));
        $this->mock(JikanAnimeService::class, function (MockInterface $mock) use ($exception): void {
            $mock->shouldReceive('search')->once()->andThrow($exception);
        });

        $response = $this->getJson(route('anime.external-search', ['q' => 'Frieren']));

        $response
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'External anime search is temporarily unavailable.',
            ]);
        Exceptions::assertReported(JikanUnavailableException::class);
    }

    public function test_external_search_returns_429_when_dedicated_rate_limit_is_exceeded(): void
    {
        RateLimiter::for('anime-external-search', function (Request $request): Limit {
            return Limit::perMinute(1)->by($request->ip());
        });

        $this->mock(JikanAnimeService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')->once()->with('Frieren')->andReturn([]);
        });

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->getJson(route('anime.external-search', ['q' => 'Frieren']))
            ->assertOk();

        $this->getJson(route('anime.external-search', ['q' => 'Frieren']))
            ->assertTooManyRequests();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'missing query' => [[], 'The q field is required.'],
            'non-string query' => [['q' => ['Frieren']], 'The q field must be a string.'],
            'query exceeds maximum length' => [
                ['q' => str_repeat('a', 101)],
                'The q field must not be greater than 100 characters.',
            ],
        ];
    }
}
