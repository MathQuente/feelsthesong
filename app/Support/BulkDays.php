<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Days for songs picked by hand, right before the first day of their mode or after the last. */
class BulkDays
{
    public const BEFORE = 'before';

    public const AFTER = 'after';

    /** The oldest day the panel takes. */
    private const FLOOR = '2000-01-01';

    /**
     * Which of the marked songs can take a day, and why the others cannot.
     *
     * @param  Collection<int, Song>  $marked
     * @return array{songs: Collection<int, Song>, scheduled: int, unplayable: int}
     */
    public static function pick(string $category, Collection $marked): array
    {
        $ids = $marked->modelKeys();
        $scheduled = Song::whereKey($ids)->whereHas('dailyChallenges')->count();
        $songs = Song::playable($category)->whereKey($ids)->whereDoesntHave('dailyChallenges')->get();

        return ['songs' => $songs, 'scheduled' => $scheduled, 'unplayable' => count($ids) - $scheduled - $songs->count()];
    }

    /** @throws InvalidArgumentException when the days before would pass the floor */
    public static function start(string $category, int $count, string $position): Carbon
    {
        if ($position === self::AFTER) {
            return ScheduleGenerator::nextAvailableDate($category);
        }

        $first = DailyChallenge::where('category', $category)->min('date');
        $start = ($first ? Carbon::parse($first) : Carbon::today())->startOfDay()->subDays($count);

        if ($start->toDateString() < self::FLOOR) {
            throw new InvalidArgumentException('Não há dias livres antes: passaria de 01/01/2000.');
        }

        return $start;
    }

    /**
     * One day each, mixed, without repeating an artist where the new days meet the old ones.
     *
     * @param  Collection<int, Song>  $songs
     *
     * @throws InvalidArgumentException when the days before would pass the floor
     * @throws UniqueConstraintViolationException when one of the dates was taken meanwhile
     */
    public static function create(string $category, Collection $songs, string $position): void
    {
        $start = self::start($category, $songs->count(), $position);
        $before = $position === self::BEFORE;

        // The days next to the new ones, the closest last.
        $neighbours = DailyChallenge::with('song')->where('category', $category)
            ->orderBy('date', $before ? 'asc' : 'desc')
            ->limit(ScheduleSpacer::ARTIST_GAP)
            ->get()
            ->reverse()
            ->map(fn (DailyChallenge $day) => $day->song)
            ->values();

        $ordered = ScheduleSpacer::order($songs, ScheduleGenerator::spacingKey($category), $neighbours);

        // Before the first day the order is built from that day backwards.
        ScheduleGenerator::insert($before ? $ordered->reverse() : $ordered, $category, $start);
    }
}
