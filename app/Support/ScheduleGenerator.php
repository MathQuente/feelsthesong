<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Gives every playable song of a mode without a day its own day, spacing franchises and artists. */
class ScheduleGenerator
{
    /**
     * @return array{count: int, start: Carbon|null} count 0 when every song already has a day
     *
     * @throws InvalidArgumentException when the start date overlaps days that exist
     */
    public static function generate(string $category, ?Carbon $start = null): array
    {
        $songs = Song::playable($category)->whereDoesntHave('dailyChallenges')->get(['id', 'artist', 'genre', 'franchise', 'work']);

        if ($songs->isEmpty()) {
            return ['count' => 0, 'start' => null];
        }

        $ordered = ScheduleSpacer::order($songs, self::spacingKey($category));

        $start ??= self::nextAvailableDate($category);

        if (DailyChallenge::where('category', $category)->whereDate('date', '>=', $start)->exists()) {
            throw new InvalidArgumentException("There are challenges on or after {$start->toDateString()}. Pick a later start.");
        }

        $rows = $ordered->values()->map(fn (Song $song, int $index) => [
            'song_id' => $song->id,
            'category' => $category,
            'date' => $start->copy()->addDays($index)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::transaction(fn () => $rows->chunk(500)->each(fn ($chunk) => DailyChallenge::insert($chunk->all())));

        return ['count' => $rows->count(), 'start' => $start];
    }

    /**
     * What neighbouring days must not repeat. Openings and game tracks have no genre worth
     * spacing, so each franchise is kept apart instead; null keeps the genre spacing.
     *
     * @return (\Closure(Song): string)|null
     */
    public static function spacingKey(string $category): ?\Closure
    {
        return $category === DailyChallenge::GENERAL
            ? null
            : fn (Song $song) => (string) ($song->franchise ?? $song->work);
    }

    private static function nextAvailableDate(string $category): Carbon
    {
        $lastDate = DailyChallenge::where('category', $category)->max('date');

        return $lastDate ? Carbon::today()->max(Carbon::parse($lastDate)->addDay()) : Carbon::today();
    }
}
