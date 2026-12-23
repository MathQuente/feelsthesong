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

    /**
     * A song for a day whose song was taken out: one still without a day, far enough from the
     * days around it. When none keeps the distance, the closest fit; null when nothing is left.
     */
    public static function replacementFor(DailyChallenge $day): ?Song
    {
        $category = $day->category;
        $key = self::spacingKey($category) ?? fn (Song $song) => ScheduleSpacer::group($song->genre);
        $date = Carbon::parse($day->date);

        $around = DailyChallenge::with('song')
            ->where('category', $category)
            ->whereKeyNot($day->id)
            ->whereBetween('date', [$date->copy()->subDays(ScheduleSpacer::ARTIST_GAP)->toDateString(), $date->copy()->addDays(ScheduleSpacer::ARTIST_GAP)->toDateString()])
            ->get();

        $near = $around->filter(fn (DailyChallenge $other) => abs($date->diffInDays(Carbon::parse($other->date))) <= ScheduleSpacer::GENRE_GAP);
        $groups = $near->map(fn (DailyChallenge $other) => $key($other->song))->all();
        // A blank artist is unknown, not one artist.
        $artists = $around->map(fn (DailyChallenge $other) => $other->song->artist)->filter()->all();

        $candidates = Song::playable($category)->whereDoesntHave('dailyChallenges')->get()->shuffle();

        return $candidates->first(fn (Song $song) => ! in_array($key($song), $groups, true) && ! in_array($song->artist, $artists, true))
            ?? $candidates->first(fn (Song $song) => ! in_array($key($song), $groups, true))
            ?? $candidates->first();
    }

    private static function nextAvailableDate(string $category): Carbon
    {
        $lastDate = DailyChallenge::where('category', $category)->max('date');

        return $lastDate ? Carbon::today()->max(Carbon::parse($lastDate)->addDay()) : Carbon::today();
    }
}
