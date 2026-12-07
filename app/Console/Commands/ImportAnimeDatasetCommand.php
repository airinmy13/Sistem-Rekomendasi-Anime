<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class ImportAnimeDatasetCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'anime:import
        {--path= : Path to the preprocessed anime_data.json file}
        {--fresh : Clear existing anime catalog tables before importing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import the preprocessed anime dataset and recommendations into the database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = is_string($this->option('path')) && trim($this->option('path')) !== ''
            ? trim($this->option('path'))
            : (string) config('anime.data_path');

        if (! File::exists($path)) {
            $this->error("Dataset file not found: {$path}");

            return self::FAILURE;
        }

        try {
            $records = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $this->error("Invalid JSON in {$path}: {$exception->getMessage()}");

            return self::FAILURE;
        }

        if (! is_array($records) || ! array_is_list($records)) {
            $this->error('The anime dataset must contain a JSON list.');

            return self::FAILURE;
        }

        $now = now();
        $animeRows = [];
        $uniqueGenres = [];
        $validIds = [];

        foreach ($records as $index => $record) {
            if (! is_array($record) || ! isset($record['id']) || ! is_numeric($record['id'])) {
                $this->error("Invalid anime record at index {$index}.");

                return self::FAILURE;
            }

            $id = (int) $record['id'];
            $title = trim((string) ($record['title'] ?? $record['name'] ?? ''));
            $titleLower = Str::lower($title);
            $studio = trim((string) ($record['studio'] ?? $record['studios'] ?? ''));

            $validIds[$id] = true;
            $animeRows[] = [
                'id' => $id,
                'popularity_rank' => $index + 1,
                'title' => Str::limit($title, 255, ''),
                'title_lower' => Str::limit($titleLower, 255, ''),
                'acronym' => Str::limit($this->titleAcronym($titleLower), 32, ''),
                'year' => isset($record['year']) && is_numeric($record['year']) ? (int) $record['year'] : null,
                'type' => Str::limit(trim((string) ($record['type'] ?? '')), 32, ''),
                'episodes' => Str::limit(trim((string) ($record['episodes'] ?? '')), 64, ''),
                'score' => is_numeric($record['score'] ?? null) ? round((float) $record['score'], 2) : 0.0,
                'studio' => Str::limit($studio, 255, ''),
                'studio_lower' => Str::limit(Str::lower($studio), 255, ''),
                'image' => Str::limit(trim((string) ($record['image'] ?? '')), 500, ''),
                'trailer' => Str::limit(trim((string) ($record['trailer'] ?? '')), 500, ''),
                'synopsis' => isset($record['synopsis']) ? (string) $record['synopsis'] : null,
                'samehadaku_url' => Str::limit(trim((string) ($record['samehadaku_url'] ?? '')), 500, ''),
                'anime_planet_url' => Str::limit(trim((string) ($record['anime_planet_url'] ?? '')), 500, ''),
                'slug' => Str::limit(trim((string) ($record['slug'] ?? '')), 255, ''),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            foreach ((array) ($record['genres'] ?? []) as $genre) {
                $genreName = trim((string) $genre);

                if ($genreName !== '') {
                    $uniqueGenres[Str::lower($genreName)] = $genreName;
                }
            }
        }

        $this->info('Importing '.count($animeRows).' anime into '.config('database.default').'...');

        DB::transaction(function () use ($animeRows, $uniqueGenres, $records, $validIds, $now): void {
            if ($this->option('fresh')) {
                DB::table('anime_recommendations')->delete();
                DB::table('anime_genre')->delete();
                DB::table('animes')->delete();
                DB::table('genres')->delete();
            } else {
                DB::table('anime_recommendations')->delete();
                DB::table('anime_genre')->delete();
            }

            foreach (array_chunk($animeRows, 250) as $chunk) {
                DB::table('animes')->upsert(
                    $chunk,
                    ['id'],
                    [
                        'popularity_rank',
                        'title',
                        'title_lower',
                        'acronym',
                        'year',
                        'type',
                        'episodes',
                        'score',
                        'studio',
                        'studio_lower',
                        'image',
                        'trailer',
                        'synopsis',
                        'samehadaku_url',
                        'anime_planet_url',
                        'slug',
                        'updated_at',
                    ],
                );
            }

            $genreRows = [];
            foreach ($uniqueGenres as $lower => $name) {
                $genreRows[] = [
                    'name' => $name,
                    'name_lower' => $lower,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($genreRows !== []) {
                DB::table('genres')->upsert($genreRows, ['name_lower'], ['name', 'updated_at']);
            }

            $genreIdsByLower = DB::table('genres')->pluck('id', 'name_lower')->all();

            $genrePivotRows = [];
            $recommendationRows = [];

            foreach ($records as $record) {
                $animeId = (int) $record['id'];
                $seenGenres = [];

                foreach ((array) ($record['genres'] ?? []) as $genre) {
                    $lower = Str::lower(trim((string) $genre));

                    if ($lower !== '' && isset($genreIdsByLower[$lower]) && ! isset($seenGenres[$lower])) {
                        $seenGenres[$lower] = true;
                        $genrePivotRows[] = [
                            'anime_id' => $animeId,
                            'genre_id' => (int) $genreIdsByLower[$lower],
                        ];
                    }
                }

                $seenRecs = [];
                $position = 1;

                foreach ((array) ($record['recommendations'] ?? []) as $rec) {
                    $recId = isset($rec['id']) && is_numeric($rec['id']) ? (int) $rec['id'] : null;

                    if (
                        $recId === null
                        || $recId === $animeId
                        || ! isset($validIds[$recId])
                        || isset($seenRecs[$recId])
                    ) {
                        continue;
                    }

                    $seenRecs[$recId] = true;
                    $recommendationRows[] = [
                        'anime_id' => $animeId,
                        'recommended_anime_id' => $recId,
                        'match_score' => is_numeric($rec['match'] ?? null) ? round((float) $rec['match'], 1) : 0.0,
                        'position' => $position++,
                    ];
                }
            }

            foreach (array_chunk($genrePivotRows, 1000) as $chunk) {
                DB::table('anime_genre')->insert($chunk);
            }

            foreach (array_chunk($recommendationRows, 1000) as $chunk) {
                DB::table('anime_recommendations')->insert($chunk);
            }
        });

        $cacheStore = Cache::store((string) config('anime.cache_store', 'file'));
        $cacheStore->forget('anime-db:meta:v1');

        $this->info('Anime dataset import completed successfully.');

        return self::SUCCESS;
    }

    private function titleAcronym(string $titleLower): string
    {
        $words = preg_split('/[^a-z0-9]+/', $titleLower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = '';

        foreach ($words as $word) {
            $initials .= $word[0];
        }

        return $initials;
    }
}
