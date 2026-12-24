<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A day that is today or gone, written or rewritten from the panel. */
class AiredDay
{
    /** Today or before. */
    public static function covers(mixed $date): bool
    {
        return filled($date) && Carbon::parse($date)->startOfDay()->lte(today());
    }

    /**
     * A swapped song comes with a new day id: rounds saved in the browser are keyed by it, so
     * nobody's old guesses are judged against the new song. A song that was still to come moves
     * here.
     */
    public static function put(string $category, CarbonInterface $date, int $songId, ?DailyChallenge $replacing = null): DailyChallenge
    {
        if ($replacing?->song_id === $songId) {
            return $replacing;
        }

        return DB::transaction(function () use ($category, $date, $songId, $replacing) {
            $replacing?->delete();
            $day = DailyChallenge::create(['category' => $category, 'date' => $date->toDateString(), 'song_id' => $songId]);

            // The latest first, so a day about to be freed is never the one handed on.
            DailyChallenge::where('category', $category)->where('song_id', $songId)->upcoming()->orderByDesc('date')->get()
                ->each(fn (DailyChallenge $left) => self::refill($left));

            return $day;
        });
    }

    /**
     * The days on air that hold any of these songs.
     *
     * @param  array<int, int|string>  $songIds
     * @return Builder<DailyChallenge>
     */
    public static function daysOf(array $songIds): Builder
    {
        return DailyChallenge::whereIn('song_id', $songIds)->released();
    }

    /**
     * Takes deactivated songs off the days on air: each keeps its date and gets another song, one
     * waiting for a day or, with none, one from the end of the schedule, which gets shorter. A day
     * with no song left to give stays as it is, since removing it would renumber the ones after.
     * No song is handed out twice.
     *
     * @param  Collection<int, Song>  $songs
     * @return array{replaced: int, kept: int}
     */
    public static function withdraw(Collection $songs): array
    {
        return DB::transaction(function () use ($songs) {
            $days = self::daysOf($songs->where('active', false)->modelKeys())->orderBy('date')->get();
            $given = [];

            foreach ($days as $day) {
                $replacement = ScheduleGenerator::replacementFor($day, $given, pull: true);

                if ($replacement) {
                    self::put($day->category, $day->date, $replacement->id, $day);
                    $given[] = $replacement->id;
                }
            }

            return ['replaced' => count($given), 'kept' => $days->count() - count($given)];
        });
    }

    /**
     * A day still to come whose song moved away: one waiting for a day takes it; with none, the
     * queue gets a day shorter, so nothing repeats and no date is left empty.
     */
    private static function refill(DailyChallenge $day): void
    {
        if (Song::playable($day->category)->whereDoesntHave('dailyChallenges')->exists()) {
            $day->update(['song_id' => ScheduleGenerator::replacementFor($day)?->id]);

            return;
        }

        $last = DailyChallenge::where('category', $day->category)->whereDate('date', '>', $day->date)
            ->orderByDesc('date')->first();

        if ($last === null) {
            $day->delete();

            return;
        }

        $songId = $last->song_id;
        $last->delete();
        $day->update(['song_id' => $songId]);
    }
}
