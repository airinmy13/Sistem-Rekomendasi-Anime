<?php

namespace Tests\Feature\Repositories;

use App\Repositories\AnimeDataRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DatabaseAnimeDataRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private string $fixturePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->fixturePath = sys_get_temp_dir().'/animatch-db-fixture-'.uniqid('', true).'.json';

        config([
            'anime.driver' => 'database',
            'anime.cache_store' => 'array',
            'anime.data_path' => $this->fixturePath,
        ]);

        Cache::store('array')->clear();
    }

    protected function tearDown(): void
    {
        if (File::exists($this->fixturePath)) {
            File::delete($this->fixturePath);
        }

        parent::tearDown();
    }

    public function test_import_command_populates_database_and_repository_queries_work_end_to_end(): void
    {
        $this->writeFixtureDataset();

        $this->artisan('anime:import', ['--path' => $this->fixturePath, '--fresh' => true])
            ->assertSuccessful();

        $this->assertSame(5, DB::table('animes')->count());
        $this->assertSame(5, DB::table('genres')->count());
        $this->assertSame(2, DB::table('anime_recommendations')->count());

        $repository = app(AnimeDataRepository::class);

        $this->assertSame(5, $repository->count());
        $this->assertSame(['Action', 'Adventure', 'Drama', 'Fantasy', 'Suspense'], $repository->genres());
        $this->assertSame(['TV', 'Movie'], $repository->types());
        $this->assertSame([16498, 20], array_column($repository->top(2), 'id'));

        // Abbreviation alias ("aot") and dynamic acronym ("aots")
        $this->assertSame(16498, $repository->search('aot')[0]['id']);
        $this->assertSame(20, $repository->search('naruto')[0]['id']);
        $this->assertSame(16498, $repository->search('titan attack')[0]['id']);
        $this->assertSame(16498, $repository->search('wit studio')[0]['id']);

        // Paginate with genre, type, and newest sort
        $movies = $repository->paginate(null, 'newest', 1, 5, 'Movie');
        $this->assertSame([99999], array_column($movies['data'], 'id'));
        $this->assertSame(1, $movies['total']);

        // Recommendations without N+1
        $recs = $repository->recommendationsFor(16498);
        $this->assertNotNull($recs);
        $this->assertSame('Attack on Titan', $recs['source']['title']);
        $this->assertSame([5114], array_column($recs['recommendations'], 'id'));
        $this->assertSame(74.0, $recs['recommendations'][0]['matchScore']);

        // Genre fallback excluding reference ID and franchise
        $genreFallback = $repository->recommendByGenres(['Action', 'Adventure', 'Fantasy'], excludeId: 20, excludeTitle: 'Naruto');
        $this->assertSame([5114, 99999, 25777, 16498], array_column(array_column($genreFallback, 'anime'), 'id'));
        $this->assertSame(100, $genreFallback[0]['genreMatchScore']);

        // Random returns a valid anime
        $random = $repository->random();
        $this->assertNotNull($random);
        $this->assertArrayHasKey('title', $random);
    }

    public function test_http_endpoints_serve_anime_catalog_from_database_driver(): void
    {
        $this->writeFixtureDataset();

        $this->artisan('anime:import', ['--path' => $this->fixturePath, '--fresh' => true])
            ->assertSuccessful();

        $this->get(route('anime.index'))
            ->assertOk()
            ->assertViewHas('totalCount', 5);

        $this->getJson(route('anime.search', ['q' => 'aot', 'limit' => 10]))
            ->assertOk()
            ->assertJsonPath('0.id', 16498)
            ->assertJsonPath('0.title', 'Attack on Titan');

        $this->getJson(route('anime.recommendations', ['id' => 16498]))
            ->assertOk()
            ->assertJsonPath('strategy', 'cosine_similarity')
            ->assertJsonPath('source.id', 16498)
            ->assertJsonPath('recommendations.0.id', 5114);

        $this->getJson(route('anime.browse', ['type' => 'Movie', 'sort' => 'newest']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 99999);
    }

    private function writeFixtureDataset(): void
    {
        $fixture = [
            [
                'id' => 16498,
                'title' => 'Attack on Titan',
                'name' => 'Attack on Titan',
                'year' => 2013,
                'genres' => ['Action', 'Drama', 'Suspense'],
                'type' => 'TV',
                'episodes' => '25 Episode',
                'score' => 8.56,
                'studio' => 'Wit Studio',
                'studios' => 'Wit Studio',
                'image' => 'https://cdn.myanimelist.net/images/anime/10/47347l.jpg',
                'trailer' => 'https://www.youtube.com/watch?v=LHtdKWJdif4',
                'synopsis' => 'Humanity fights against Titans behind giant walls.',
                'samehadaku_url' => 'https://v2.samehadaku.how/?s=Attack+on+Titan',
                'anime_planet_url' => 'https://www.anime-planet.com/anime/all?name=Attack+on+Titan',
                'slug' => 'attack-on-titan',
                'recommendations' => [
                    ['id' => 5114, 'match' => 74.2],
                ],
            ],
            [
                'id' => 20,
                'title' => 'Naruto',
                'name' => 'Naruto',
                'year' => 2002,
                'genres' => ['Action', 'Adventure', 'Fantasy'],
                'type' => 'TV',
                'episodes' => '220 Episode',
                'score' => 8.01,
                'studio' => 'Pierrot',
                'studios' => 'Pierrot',
                'image' => 'https://cdn.myanimelist.net/images/anime/13/17405l.jpg',
                'trailer' => '',
                'synopsis' => 'A young ninja seeks recognition and dreams of becoming Hokage.',
                'samehadaku_url' => 'https://v2.samehadaku.how/?s=Naruto',
                'anime_planet_url' => 'https://www.anime-planet.com/anime/all?name=Naruto',
                'slug' => 'naruto',
                'recommendations' => [
                    ['id' => 5114, 'match' => 68.5],
                ],
            ],
            [
                'id' => 5114,
                'title' => 'Fullmetal Alchemist: Brotherhood',
                'name' => 'Fullmetal Alchemist: Brotherhood',
                'year' => 2009,
                'genres' => ['Action', 'Adventure', 'Fantasy'],
                'type' => 'TV',
                'episodes' => '64 Episode',
                'score' => 9.10,
                'studio' => 'Bones',
                'studios' => 'Bones',
                'image' => 'https://cdn.myanimelist.net/images/anime/1208/94745l.jpg',
                'trailer' => '',
                'synopsis' => 'Two brothers search for the Philosopher Stone.',
                'samehadaku_url' => 'https://v2.samehadaku.how/?s=Fullmetal+Alchemist+Brotherhood',
                'anime_planet_url' => 'https://www.anime-planet.com/anime/all?name=Fullmetal+Alchemist%3A+Brotherhood',
                'slug' => 'fullmetal-alchemist-brotherhood',
                'recommendations' => [],
            ],
            [
                'id' => 25777,
                'title' => 'Attack on Titan Season 2',
                'name' => 'Attack on Titan Season 2',
                'year' => 2017,
                'genres' => ['Action', 'Drama'],
                'type' => 'TV',
                'episodes' => '12 Episode',
                'score' => 8.53,
                'studio' => 'Wit Studio',
                'studios' => 'Wit Studio',
                'image' => 'https://cdn.myanimelist.net/images/anime/4/84177l.jpg',
                'trailer' => '',
                'synopsis' => 'The Survey Corps uncovers more secrets about the Titans.',
                'samehadaku_url' => 'https://v2.samehadaku.how/?s=Attack+on+Titan+Season+2',
                'anime_planet_url' => 'https://www.anime-planet.com/anime/all?name=Attack+on+Titan+Season+2',
                'slug' => 'attack-on-titan-season-2',
                'recommendations' => [],
            ],
            [
                'id' => 99999,
                'title' => 'Skybound Chronicle',
                'name' => 'Skybound Chronicle',
                'year' => 2024,
                'genres' => ['Adventure', 'Fantasy'],
                'type' => 'Movie',
                'episodes' => 'Movie / Special',
                'score' => 8.40,
                'studio' => 'Madhouse',
                'studios' => 'Madhouse',
                'image' => 'https://cdn.myanimelist.net/images/anime/1015/138006l.jpg',
                'trailer' => '',
                'synopsis' => 'An aerial fantasy journey across floating islands.',
                'samehadaku_url' => 'https://v2.samehadaku.how/?s=Skybound+Chronicle',
                'anime_planet_url' => 'https://www.anime-planet.com/anime/all?name=Skybound+Chronicle',
                'slug' => 'skybound-chronicle',
                'recommendations' => [],
            ],
        ];

        File::put($this->fixturePath, json_encode($fixture, JSON_THROW_ON_ERROR));
    }
}
