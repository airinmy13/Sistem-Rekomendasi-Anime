<?php

use App\Http\Controllers\AnimeController;
use App\Http\Controllers\DataMiningController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AnimeController::class, 'index'])->name('anime.index');
Route::get('/data-mining', [DataMiningController::class, 'index'])->name('datamining.index');
