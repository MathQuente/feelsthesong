<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Support\Facades\DB;

/** Reorders the songs of the days still to come, of the days over, or of every day, keeping the dates. */
class ScheduleShuffler
{
    /**
     * Only active, complete songs move; a day whose song fell out of the game keeps it, so nothing
     * is deleted. Franchises (or genres, in the general mode) are kept apart as in a fresh schedule.
     *
     * @param  'upcoming'|'released'|'all'  $which  "released" are the days over, without today. Players
     *                                              who finished a day that moves keep a result that is
     *                                              judged against the new song
     * @return int how many days got a new song
     */
    public static function shuffle(string $category, string $which = 'upcoming'): int
    {
        $days = DailyChallenge::with('song')->where('category', $category)
            ->when($which === 'upcoming', fn ($query) => $query->upcoming())
            ->when($which === 'released', fn ($query) => $query->whereDate('date', '<', today()))
            ->orderBy('date')->get();
        $playable = Song::playable($category)->whereIn('id', $days->pluck('song_id'))->pluck('id')->flip();
        $movable = $days->filter(fn (DailyChallenge $day) => $playable->has($day->song_id))->values();

        if ($movable->count() < 2) {
            return 0;
        }

        $songs = ScheduleSpacer::order($movable->pluck('song'), ScheduleGenerator::spacingKey($category))->values();

        DB::transaction(fn () => $movable->each(fn (DailyChallenge $day, int $i) => $day->update(['song_id' => $songs[$i]->id])));

        return $movable->count();
    }
}
