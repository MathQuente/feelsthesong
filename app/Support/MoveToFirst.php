<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Takes songs from days still to come and gives each a new day before the first of its mode, so
 * it becomes number 1. No day on air changes; the days still to come close the gaps and the
 * schedule ends earlier.
 *
 * @phpstan-type Plan array{
 *     songs: Collection<int, Song>, changes: array<int, int>, removed: array<int, int|string>,
 *     moved: int, leftOut: int, start: ?Carbon, end: ?Carbon
 * }
 */
class MoveToFirst
{
    /**
     * What bringing these days would do, without doing it. A song that already aired stays, since
     * it would be on two days that are over.
     *
     * @param  array<int, int|string>  $dayIds
     * @return Plan `start` is the date of the new number 1 and `end` the last date left
     *
     * @throws InvalidArgumentException when the new days would pass the floor
     */
    public static function plan(string $category, array $dayIds): array
    {
        $days = DailyChallenge::with('song')->where('category', $category)->orderBy('date')->get();
        $upcoming = $days->reject->isReleased()->values();
        $aired = $days->filter->isReleased()->pluck('song_id')->flip();

        $picked = ScheduleShuffler::movable($category, $upcoming)->whereIn('id', $dayIds)
            ->reject(fn (DailyChallenge $day) => $aired->has($day->song_id))
            ->unique('song_id')->values();

        $plan = [
            'songs' => new Collection($picked->map(fn (DailyChallenge $day): Song => $day->song)->all()),
            'changes' => [], 'removed' => [],
            'moved' => $picked->count(), 'leftOut' => count($dayIds) - $picked->count(),
            'start' => null, 'end' => null,
        ];

        if ($picked->isEmpty()) {
            return $plan;
        }

        $rest = $upcoming->whereNotIn('id', $picked->modelKeys())->values();

        foreach ($rest as $i => $day) {
            if ($upcoming[$i]->song_id !== $day->song_id) {
                $plan['changes'][$upcoming[$i]->id] = $day->song_id;
            }
        }

        $plan['removed'] = $upcoming->slice($rest->count())->modelKeys();
        $plan['start'] = BulkDays::start($category, $picked->count(), BulkDays::BEFORE);
        $plan['end'] = $days->whereNotIn('id', $plan['removed'])->last()?->date;

        return $plan;
    }

    /**
     * @param  array<int, int|string>  $dayIds
     * @return Plan
     *
     * @throws InvalidArgumentException when the new days would pass the floor
     * @throws UniqueConstraintViolationException when one of the dates was taken meanwhile
     */
    public static function move(string $category, array $dayIds): array
    {
        return ScheduleRewrite::locked($category, function () use ($category, $dayIds) {
            $plan = self::plan($category, $dayIds);

            if ($plan['start'] !== null) {
                DailyChallenge::whereKey($plan['removed'])->delete();
                ScheduleRewrite::write(DailyChallenge::whereKey(array_keys($plan['changes']))->get(), $plan['changes']);
                ScheduleGenerator::insert($plan['songs'], $category, $plan['start']);
            }

            return $plan;
        });
    }
}
