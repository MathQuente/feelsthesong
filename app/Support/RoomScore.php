<?php

namespace App\Support;

/** What a right answer is worth in a room: mostly the attempt, partly the speed. */
class RoomScore
{
    private const BY_MISSES = [1000, 800, 650, 500, 350, 200];

    private const SPEED = 500;

    public static function points(int $misses, int $secondsLeft, int $roundSeconds): int
    {
        return self::BY_MISSES[$misses] + (int) round(self::SPEED * max(0, $secondsLeft) / $roundSeconds);
    }
}
