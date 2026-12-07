<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Anime extends Model
{
    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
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
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'popularity_rank' => 'integer',
            'year' => 'integer',
            'score' => 'float',
        ];
    }

    /**
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'anime_genre', 'anime_id', 'genre_id')
            ->orderBy('genres.name');
    }

    /**
     * @return BelongsToMany<self, $this>
     */
    public function recommendedAnimes(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'anime_recommendations',
            'anime_id',
            'recommended_anime_id',
        )
            ->withPivot(['match_score', 'position'])
            ->orderBy('anime_recommendations.position');
    }

    /**
     * Convert the Eloquent model into the standard array payload expected by controllers.
     *
     * @return array<string, mixed>
     */
    public function toDatasetArray(): array
    {
        $genres = $this->relationLoaded('genres')
            ? $this->genres->pluck('name')->values()->all()
            : [];

        return [
            'id' => (int) $this->id,
            'title' => (string) $this->title,
            'name' => (string) $this->title,
            'year' => $this->year !== null ? (int) $this->year : null,
            'genres' => $genres,
            'type' => (string) $this->type,
            'episodes' => (string) $this->episodes,
            'score' => round((float) $this->score, 2),
            'studio' => (string) $this->studio,
            'studios' => (string) $this->studio,
            'image' => (string) $this->image,
            'trailer' => (string) $this->trailer,
            'synopsis' => (string) ($this->synopsis ?? ''),
            'samehadaku_url' => (string) $this->samehadaku_url,
            'anime_planet_url' => (string) $this->anime_planet_url,
            'slug' => (string) $this->slug,
        ];
    }
}
