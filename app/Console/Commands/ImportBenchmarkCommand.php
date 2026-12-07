<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

class ImportBenchmarkCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'anime:import-benchmark
        {--path= : Path to algorithm_recommendations.json}
        {--fresh : Clear existing comparison recommendations before importing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import precomputed multi-algorithm comparison recommendations into the database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = is_string($this->option('path')) && trim($this->option('path')) !== ''
            ? trim($this->option('path'))
            : (string) config('anime.algorithm_recommendations_path');

        if (! File::exists($path)) {
            $this->error("Comparison dataset not found: {$path}");

            return self::FAILURE;
        }

        try {
            $payload = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $this->error("Invalid JSON in {$path}: {$exception->getMessage()}");

            return self::FAILURE;
        }

        if (! is_array($payload)) {
            $this->error('Comparison payload must be a JSON object keyed by algorithm.');

            return self::FAILURE;
        }

        $validIds = array_flip(DB::table('animes')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());

        if ($validIds === []) {
            $this->error('No anime rows found in database. Run `php artisan anime:import --fresh` first.');

            return self::FAILURE;
        }

        $rows = [];

        foreach ($payload as $algorithm => $animeMap) {
            if (! is_string($algorithm) || ! is_array($animeMap)) {
                continue;
            }

            foreach ($animeMap as $sourceIdRaw => $recs) {
                $sourceId = (int) $sourceIdRaw;

                if (! isset($validIds[$sourceId]) || ! is_array($recs)) {
                    continue;
                }

                $position = 1;

                foreach ($recs as $rec) {
                    $recId = isset($rec['id']) && is_numeric($rec['id']) ? (int) $rec['id'] : null;

                    if ($recId === null || $recId === $sourceId || ! isset($validIds[$recId])) {
                        continue;
                    }

                    $rows[] = [
                        'algorithm' => $algorithm,
                        'anime_id' => $sourceId,
                        'recommended_anime_id' => $recId,
                        'similarity_score' => is_numeric($rec['match'] ?? null) ? round((float) $rec['match'], 1) : 0.0,
                        'position' => $position++,
                    ];
                }
            }
        }

        $this->info('Importing '.count($rows).' comparison rows into '.config('database.default').'...');

        DB::transaction(function () use ($rows): void {
            if ($this->option('fresh')) {
                DB::table('algorithm_recommendations')->delete();
            } else {
                DB::table('algorithm_recommendations')->delete();
            }

            foreach (array_chunk($rows, 1500) as $chunk) {
                DB::table('algorithm_recommendations')->insert($chunk);
            }
        });

        $this->info('Algorithm benchmark recommendations imported successfully.');

        return self::SUCCESS;
    }
}
