<?php

namespace Tests\Feature\Repositories;

use App\Repositories\AnimeDataRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AnimeDataRepositoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'anime.cache_store' => 'array',
            'anime.cache_ttl' => 86400,
            'anime.data_path' => '/tmp/animatch-test-data.json',
        ]);

        Cache::store('array')->clear();
    }

    public function test_cached_dataset_and_id_index_are_reused_across_repository_instances(): void
    {
        $this->mockDatasetFile(readCount: 1, metadataReadCount: 2);

        $firstRepository = new AnimeDataRepository;
        $secondRepository = new AnimeDataRepository;

        $this->assertSame(5, $firstRepository->count());
        $this->assertSame('Beta', $secondRepository->find(2)['title']);
    }

    public function test_search_prioritizes_exact_title_prefix_substring_and_genre_matches(): void
    {
        $this->mockDatasetFile();

        $repository = new AnimeDataRepository;

        $this->assertSame([1, 4, 5, 2], array_column($repository->search('alpha'), 'id'));
        $this->assertSame([3, 4], array_column($repository->search('action', 2), 'id'));
        $this->assertSame([3], array_column($repository->search('heroes action'), 'id'));
        $this->assertSame([5], array_column($repository->search('tas'), 'id'));
        $this->assertSame([], $repository->search('on co'));
        $this->assertSame([], $repository->search('missing'));
    }

    public function test_recommend_by_genres_ranks_by_jaccard_overlap_and_excludes_reference_franchise(): void
    {
        $this->mockDatasetFile();

        $repository = new AnimeDataRepository;
        $results = $repository->recommendByGenres(['Action', 'Comedy'], excludeId: 1, excludeTitle: 'Alpha');

        $this->assertSame([3], array_column(array_column($results, 'anime'), 'id'));
        $this->assertSame(50, $results[0]['genreMatchScore']);
    }

    public function test_paginate_filters_genres_sorts_scores_and_returns_stable_metadata(): void
    {
        $this->mockDatasetFile();

        $repository = new AnimeDataRepository;
        $firstPage = $repository->paginate('Action', 'score', 1, 1);
        $secondPage = $repository->paginate('Action', 'score', 2, 1);
        $popularPage = $repository->paginate(null, 'popular', 1, 2);
        $moviePage = $repository->paginate(null, 'newest', 1, 5, 'Movie');

        $this->assertSame([4], array_column($firstPage['data'], 'id'));
        $this->assertSame(1, $firstPage['currentPage']);
        $this->assertSame(1, $firstPage['perPage']);
        $this->assertSame(2, $firstPage['total']);
        $this->assertSame(2, $firstPage['lastPage']);
        $this->assertSame([1], array_column($secondPage['data'], 'id'));
        $this->assertSame([1, 2], array_column($popularPage['data'], 'id'));
        $this->assertSame([5, 2], array_column($moviePage['data'], 'id'));
        $this->assertSame(['Action', 'Alpha', 'Comedy', 'Fantasy'], $repository->genres());
        $this->assertSame(['TV', 'Movie'], $repository->types());
    }

    private function mockDatasetFile(int $readCount = 1, int $metadataReadCount = 1): void
    {
        $dataset = json_encode([
            [
                'id' => 1,
                'title' => 'Alpha',
                'type' => 'TV',
                'year' => 2018,
                'genres' => ['Action'],
                'score' => 7,
                'recommendations' => [['id' => 2, 'match' => 90]],
            ],
            [
                'id' => 2,
                'title' => 'Beta',
                'type' => 'Movie',
                'year' => 2020,
                'genres' => ['Alpha'],
                'score' => 9,
                'recommendations' => [['id' => 1, 'match' => 90]],
            ],
            [
                'id' => 3,
                'title' => 'Action Heroes',
                'type' => 'TV',
                'year' => 2019,
                'genres' => ['Comedy'],
                'score' => 6,
                'recommendations' => [],
            ],
            [
                'id' => 4,
                'title' => 'Alpha Begins',
                'type' => 'TV',
                'year' => 2022,
                'genres' => ['Action'],
                'score' => 8,
                'recommendations' => [],
            ],
            [
                'id' => 5,
                'title' => 'The Alpha Story',
                'type' => 'Movie',
                'year' => 2024,
                'genres' => ['Fantasy'],
                'score' => 10,
                'recommendations' => [],
            ],
        ], JSON_THROW_ON_ERROR);

        File::shouldReceive('exists')
            ->times($metadataReadCount)
            ->with('/tmp/animatch-test-data.json')
            ->andReturnTrue();
        File::shouldReceive('lastModified')
            ->times($metadataReadCount)
            ->with('/tmp/animatch-test-data.json')
            ->andReturn(1234567890);
        File::shouldReceive('size')
            ->times($metadataReadCount)
            ->with('/tmp/animatch-test-data.json')
            ->andReturn(strlen($dataset));
        File::shouldReceive('get')
            ->times($readCount)
            ->with('/tmp/animatch-test-data.json')
            ->andReturn($dataset);
    }
}
