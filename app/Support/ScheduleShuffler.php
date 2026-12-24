<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Database\Eloquent\Collection;

/** Reorders the songs of the days still to come, of the days over, or of every day, keeping the dates. */
class ScheduleShuffler
{
    /**
     * The days whose song is still in the game, the only ones that change places.
     *
     * @param  Collection<int, DailyChallenge>  $days
     * @return Collection<int, DailyChallenge>
     */
    public static function movable(string $category, Collection $days): Collection
    {
        $playable = Song::playable($category)->whereIn('id', $days->pluck('song_id'))->pluck('id')->flip();

        return $days->filter(fn (DailyChallenge $day) => $playable->has($day->song_id));
    }

    /**
     * Only active, complete songs move; a day whose song fell out of the game keeps it, so nothing
     * is deleted. Franchises (or genres, in the general mode) are kept apart as in a fresh schedule.
     *
     * @param  'upcoming'|'released'|'all'  $which  "released" are the days over, without today
     * @return int how many days got a new song
     */
    public static function shuffle(string $category, string $which = 'upcoming'): int
    {
        return ScheduleRewrite::locked($category, fn () => self::reorder($category, $which));
    }

    /** @param  'upcoming'|'released'|'all'  $which */
    private static function reorder(string $category, string $which): int
    {
        $days = DailyChallenge::with('song')->where('category', $category)
            ->when($which === 'upcoming', fn ($query) => $query->upcoming())
            ->when($which === 'released', fn ($query) => $query->whereDate('date', '<', today()))
            ->orderBy('date')->get();
        $movable = self::movable($category, $days)->values();

        if ($movable->count() < 2) {
            return 0;
        }

        $songs = ScheduleSpacer::order($movable->pluck('song'), ScheduleGenerator::spacingKey($category))->values();

        $changes = [];

        foreach ($movable as $i => $day) {
            if ($day->song_id !== $songs[$i]->id) {
                $changes[$day->id] = $songs[$i]->id;
            }
        }

        ScheduleRewrite::write($movable, $changes);

        return $movable->count();
    }
}
