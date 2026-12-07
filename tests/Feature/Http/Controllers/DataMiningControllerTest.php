<?php

namespace Tests\Feature\Http\Controllers;

use Tests\TestCase;

class DataMiningControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_dashboard_renders_benchmark_and_initial_four_algorithm_comparison(): void
    {
        $response = $this->get(route('datamining.index'));

        $response
            ->assertOk()
            ->assertViewIs('data-mining')
            ->assertViewHas('benchmark', fn (array $benchmark): bool => count($benchmark['algorithms'] ?? []) === 4
                && ($benchmark['eda']['total_anime'] ?? 0) === 5000)
            ->assertViewHas('initialComparison', fn (?array $comparison): bool => $comparison !== null
                && isset($comparison['algorithms']['tfidf_cosine'])
                && isset($comparison['algorithms']['knn_euclidean'])
                && isset($comparison['algorithms']['lsa_svd'])
                && isset($comparison['algorithms']['jaccard_genre']))
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertSeeHtml('id="datamining-bootstrap"');
    }

    public function test_compare_endpoint_returns_four_algorithm_recommendations_and_stats(): void
    {
        $response = $this->getJson(route('datamining.compare', ['id' => 20]));

        $response
            ->assertOk()
            ->assertJsonPath('source.id', 20)
            ->assertJsonPath('source.title', 'Naruto')
            ->assertJsonCount(8, 'algorithms.tfidf_cosine.recommendations')
            ->assertJsonCount(8, 'algorithms.knn_euclidean.recommendations')
            ->assertJsonCount(8, 'algorithms.lsa_svd.recommendations')
            ->assertJsonCount(8, 'algorithms.jaccard_genre.recommendations')
            ->assertJsonStructure([
                'source' => ['id', 'title', 'genres', 'score'],
                'algorithms' => [
                    'tfidf_cosine' => ['recommendations', 'stats' => ['avg_similarity', 'avg_score', 'avg_genre_overlap']],
                    'knn_euclidean' => ['recommendations', 'stats' => ['avg_similarity', 'avg_score', 'avg_genre_overlap']],
                    'lsa_svd' => ['recommendations', 'stats' => ['avg_similarity', 'avg_score', 'avg_genre_overlap']],
                    'jaccard_genre' => ['recommendations', 'stats' => ['avg_similarity', 'avg_score', 'avg_genre_overlap']],
                ],
                'consensus',
            ]);
    }

    public function test_compare_endpoint_returns_404_for_unknown_anime_id(): void
    {
        $this->getJson(route('datamining.compare', ['id' => 999999999]))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Anime not found in local dataset']);
    }
}
