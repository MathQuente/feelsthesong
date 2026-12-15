<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $song_id
 * @property Carbon $date
 * @property string $category
 * @property-read Song $song
 */
class DailyChallenge extends Model
{
    public const GENERAL = 'geral';

    public const ANIMES = 'animes';

    protected $attributes = [
        'category' => self::GENERAL,
    ];

    protected $fillable = [
        'song_id', 'date', 'category',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function isReleased(): bool
    {
        return $this->date->lte(today());
    }

    /** @return BelongsTo<Song, $this> */
    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }
}
