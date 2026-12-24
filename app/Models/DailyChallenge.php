<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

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
     * The days already open in a category, oldest first, numbered by position: ids
     * jump whenever a schedule is rebuilt.
     *
     * @return Collection<int, array{id: int, number: int, date: string, was?: list<int>}>
     */
    public static function released(string $category): Collection
    {
        $days = self::where('category', $category)->released()->orderBy('date')->get()->values();
        $was = self::formerIds($category, $days);

        return $days
            ->map(fn (self $day, int $index) => [
                'id' => $day->id,
                'number' => $index + 1,
                'date' => $day->date->toDateString(),
                ...(isset($was[$day->id]) ? ['was' => $was[$day->id]] : []),
            ])
            ->toBase();
    }

    /**
     * The ids of the days that used to hold the song of each of these, whose saved results it takes.
     * Only for a day that was already over when the change was made: today's and the ones after
     * come unplayed. A song on two days gives them to the oldest.
     *
     * @param  iterable<self>  $days  released, oldest first, with every released day of their songs
     * @return array<int, list<int>> by day id
     */
    public static function formerIds(string $category, iterable $days): array
    {
        $days = collect($days);
        $retired = DB::table('retired_days')->where('category', $category)->whereIn('song_id', $days->pluck('song_id'))->orderByDesc('day_id')
            ->get(['day_id', 'song_id', 'created_at'])
            ->groupBy('song_id');
        $was = [];

        foreach ($days as $day) {
            $ids = array_values($retired->pull($day->song_id, collect())
                ->filter(fn (stdClass $old) => $day->date->toDateString() < substr($old->created_at, 0, 10))
                ->map(fn (stdClass $old) => (int) $old->day_id)
                ->all());

            if ($ids !== []) {
                $was[$day->id] = $ids;
            }
        }

        return $was;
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
