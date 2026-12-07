<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('animes', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedInteger('popularity_rank')->index();
            $table->string('title', 255);
            $table->string('title_lower', 255)->index();
            $table->string('acronym', 32)->default('')->index();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('type', 32)->default('');
            $table->string('episodes', 64)->default('');
            $table->decimal('score', 4, 2)->default(0);
            $table->string('studio', 255)->default('');
            $table->string('studio_lower', 255)->default('')->index();
            $table->string('image', 500)->default('');
            $table->string('trailer', 500)->default('');
            $table->text('synopsis')->nullable();
            $table->string('samehadaku_url', 500)->default('');
            $table->string('anime_planet_url', 500)->default('');
            $table->string('slug', 255)->default('');
            $table->timestamps();

            $table->index(['score', 'id']);
            $table->index(['year', 'score', 'id']);
            $table->index(['type', 'score', 'id']);
            $table->index(['type', 'popularity_rank']);
        });

        Schema::create('genres', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('name_lower', 64)->unique();
            $table->timestamps();
        });

        Schema::create('anime_genre', function (Blueprint $table): void {
            $table->unsignedBigInteger('anime_id');
            $table->foreignId('genre_id')->constrained('genres')->cascadeOnDelete();

            $table->primary(['anime_id', 'genre_id']);
            $table->index(['genre_id', 'anime_id']);
            $table->foreign('anime_id')->references('id')->on('animes')->cascadeOnDelete();
        });

        Schema::create('anime_recommendations', function (Blueprint $table): void {
            $table->unsignedBigInteger('anime_id');
            $table->unsignedBigInteger('recommended_anime_id');
            $table->decimal('match_score', 5, 1);
            $table->unsignedTinyInteger('position');

            $table->primary(['anime_id', 'recommended_anime_id']);
            $table->index(['anime_id', 'position']);
            $table->foreign('anime_id')->references('id')->on('animes')->cascadeOnDelete();
            $table->foreign('recommended_anime_id')->references('id')->on('animes')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('anime_recommendations');
        Schema::dropIfExists('anime_genre');
        Schema::dropIfExists('genres');
        Schema::dropIfExists('animes');
    }
};
