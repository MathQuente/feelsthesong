<?php

namespace App\Support;

use App\Models\DailyChallenge;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** How the rounds of the daily game ended, counted without knowing who played. */
class DailyResults
{
    public const LOST = 0;

    /** @param  int  $outcome  the attempt that got it, or self::LOST */
    public static function record(DailyChallenge $day, int $outcome): void
    {
        DB::table('daily_results')->upsert(
            [[
                'category' => $day->category,
                'song_id' => $day->song_id,
                'on_day' => $day->date->isSameDay(today()),
                'outcome' => $outcome,
                'total' => 1,
            ]],
            ['category', 'song_id', 'on_day', 'outcome'],
            ['total' => DB::raw('daily_results.total + 1')],
        );
    }

    /**
     * One row for each song of a category: plays, wins, win_rate, won_1 to won_6 and lost.
     *
     * @param  bool|null  $onDay  only the rounds of the day itself, only the later ones, or all
     */
    public static function totals(string $category, ?bool $onDay = null): Builder
    {
        return DB::table('daily_results')
            ->where('category', $category)
            ->when($onDay !== null, fn (Builder $query) => $query->where('on_day', $onDay))
            ->groupBy('song_id')
            ->select('song_id')
            ->selectRaw('sum(total) as plays')
            ->selectRaw('sum(case when outcome > 0 then total else 0 end) as wins')
            ->selectRaw('100.0 * sum(case when outcome > 0 then total else 0 end) / sum(total) as win_rate')
            ->selectRaw('sum(case when outcome = 1 then total else 0 end) as won_1')
            ->selectRaw('sum(case when outcome = 2 then total else 0 end) as won_2')
            ->selectRaw('sum(case when outcome = 3 then total else 0 end) as won_3')
            ->selectRaw('sum(case when outcome = 4 then total else 0 end) as won_4')
            ->selectRaw('sum(case when outcome = 5 then total else 0 end) as won_5')
            ->selectRaw('sum(case when outcome = 6 then total else 0 end) as won_6')
            ->selectRaw('sum(case when outcome = 0 then total else 0 end) as lost');
    }
}
