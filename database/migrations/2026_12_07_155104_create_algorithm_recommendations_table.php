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
        Schema::create('algorithm_recommendations', function (Blueprint $table): void {
            $table->string('algorithm', 32);
            $table->unsignedBigInteger('anime_id');
            $table->unsignedBigInteger('recommended_anime_id');
            $table->decimal('similarity_score', 5, 1);
            $table->unsignedTinyInteger('position');

            $table->primary(['algorithm', 'anime_id', 'position']);
            $table->index(['anime_id', 'algorithm', 'position']);
            $table->foreign('anime_id')->references('id')->on('animes')->cascadeOnDelete();
            $table->foreign('recommended_anime_id')->references('id')->on('animes')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('algorithm_recommendations');
    }
};
