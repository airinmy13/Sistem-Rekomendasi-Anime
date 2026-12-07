<?php

use App\Http\Controllers\AnimeController;
use App\Http\Controllers\DataMiningController;
use App\Http\Controllers\JikanAnimeController;
use Illuminate\Support\Facades\Route;

Route::get('/anime/search', [AnimeController::class, 'search'])
    ->middleware('throttle:anime-search')
    ->name('anime.search');
Route::get('/anime/external-search', [JikanAnimeController::class, 'index'])
    ->middleware('throttle:anime-external-search')
    ->name('anime.external-search');
Route::get('/anime', [AnimeController::class, 'browse'])
    ->middleware('throttle:anime-search')
    ->name('anime.browse');
Route::get('/anime/random', [AnimeController::class, 'random'])
    ->middleware('throttle:anime-search')
    ->name('anime.random');
Route::get('/anime/recommendations/by-genres', [AnimeController::class, 'recommendationsByGenres'])
    ->middleware('throttle:anime-recommendations')
    ->name('anime.recommendations.by-genres');
Route::get('/anime/{id}/recommendations', [AnimeController::class, 'recommendations'])
    ->whereNumber('id')
    ->middleware('throttle:anime-recommendations')
    ->name('anime.recommendations');
Route::get('/data-mining/compare/{id}', [DataMiningController::class, 'compare'])
    ->whereNumber('id')
    ->middleware('throttle:anime-recommendations')
    ->name('datamining.compare');
