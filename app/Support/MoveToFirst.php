<?php

namespace App\Support;

use App\Models\DailyChallenge;

/**
 * Brings the songs of days still to come to the first days of their mode. The others move forward
 * to make room, and the dates stay.
 */
class MoveToFirst
{
    /**
     * What bringing these days would do, without doing it. Days whose song is out of the game stay
     * where they are, so the first day taken may not be number 1.
     *
     * @param  array<int, int|string>  $dayIds
     * @return array{changes: array<int, int>, moved: int, leftOut: int, aired: int, repeats: int, position: int}
     */
    public static function plan(string $category, array $dayIds): array
    {
        $days = DailyChallenge::where('category', $category)->orderBy('date')->get();
        $movable = ScheduleShuffler::movable($category, $days);
        $picked = $movable->whereIn('id', $dayIds)->reject->isReleased();

        $plan = ['changes' => [], 'moved' => $picked->count(), 'leftOut' => count($dayIds) - $picked->count(), 'aired' => 0, 'repeats' => 0, 'position' => 1];

        if ($picked->isEmpty()) {
            return $plan;
        }

        $until = $picked->last()->date;
        $window = $movable->filter(fn (DailyChallenge $day) => $day->date->lte($until))->values();
        $order = $picked->concat($window->whereNotIn('id', $picked->modelKeys()))->pluck('song_id')->values();

        $aired = $window->filter->isReleased()->pluck('song_id')->flip();

        foreach ($window as $i => $day) {
            $songId = $order[$i];

            if ($songId === $day->song_id) {
                continue;
            }

            // Today counts too: it comes back unplayed.
            if ($day->date->gte(today()) && $aired->has($songId)) {
                $plan['repeats']++;
            }

            $plan['changes'][$day->id] = $songId;
            $plan['aired'] += (int) $day->isReleased();
        }

        $plan['position'] = $days->search(fn (DailyChallenge $day) => $day->is($window->first())) + 1;

        return $plan;
    }

    /**
     * @param  array<int, int|string>  $dayIds
     * @return array{changes: array<int, int>, moved: int, leftOut: int, aired: int, repeats: int, position: int}
     */
    public static function move(string $category, array $dayIds): array
    {
        return ScheduleRewrite::locked($category, function () use ($category, $dayIds) {
            $plan = self::plan($category, $dayIds);

            ScheduleRewrite::write(DailyChallenge::whereKey(array_keys($plan['changes']))->get(), $plan['changes']);

            return $plan;
        });
    }
}
