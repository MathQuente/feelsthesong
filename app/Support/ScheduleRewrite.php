<?php

namespace App\Support;

use App\Models\DailyChallenge;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The songs of many days changing places at once. A changed day gets a new id, so a round saved in
 * a browser is never judged against another song; for the days that were on air, what they held is
 * kept, and the result follows the song (see DailyChallenge::formerIds).
 */
class ScheduleRewrite
{
    /**
     * Runs the work with the days of the category locked, so what it reads is what it writes over.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function locked(string $category, Closure $work): mixed
    {
        return DB::transaction(function () use ($category, $work) {
            DailyChallenge::where('category', $category)->lockForUpdate()->pluck('id');

            return $work();
        });
    }

    /**
     * @param  Collection<int, DailyChallenge>  $days  holding at least the ones that change
     * @param  array<int, int>  $changes  new song by day id
     */
    public static function write(Collection $days, array $changes): void
    {
        $old = $days->whereIn('id', array_keys($changes));
        $now = now();

        $retired = $old->filter->isReleased()->map(fn (DailyChallenge $day) => [
            'day_id' => $day->id, 'song_id' => $day->song_id, 'category' => $day->category, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $rows = $old->map(fn (DailyChallenge $day) => [
            'song_id' => $changes[$day->id], 'date' => $day->date->toDateString(), 'category' => $day->category, 'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach ($retired->values()->chunk(500) as $chunk) {
            DB::table('retired_days')->insert($chunk->all());
        }

        DailyChallenge::whereKey($old->modelKeys())->delete();

        foreach ($rows->values()->chunk(500) as $chunk) {
            DailyChallenge::insert($chunk->all());
        }
    }
}
