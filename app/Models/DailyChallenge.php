<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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

    public const GAMES = 'games';

    public const CATEGORIES = [self::GENERAL, self::ANIMES, self::GAMES];

    public const LABELS = [
        self::GENERAL => 'Geral',
        self::ANIMES => 'Animes',
        self::GAMES => 'Games',
    ];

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

    /**
     * The days already open in a category, oldest first. The general game
     * numbers them by id; the other categories by position.
     *
     * @return Collection<int, array{id: int, number: int, date: string}>
     */
    public static function released(string $category): Collection
    {
        return self::where('category', $category)->whereDate('date', '<=', today())->orderBy('date')->get()
            ->values()
            ->map(fn (self $day, int $index) => [
                'id' => $day->id,
                'number' => $category === self::GENERAL ? $day->id : $index + 1,
                'date' => $day->date->toDateString(),
            ])
            ->toBase();
    }

    /**
     * Days already on air, the ones players have seen.
     *
     * @param  Builder<DailyChallenge>  $query
     */
    public function scopeReleased(Builder $query): void
    {
        $query->whereDate('date', '<=', today());
    }

    /**
     * Days still to come.
     *
     * @param  Builder<DailyChallenge>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereDate('date', '>', today());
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
