<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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

        self::insert($ordered, $category, $start);

        return ['count' => $ordered->count(), 'start' => $start];
    }

    /**
     * One day each, in this order, from the start date on.
     *
     * @param  Collection<int, Song>  $songs
     */
    public static function insert(Collection $songs, string $category, Carbon $start): void
    {
        $rows = $songs->values()->map(fn (Song $song, int $index) => [
            'song_id' => $song->id,
            'category' => $category,
            'date' => $start->copy()->addDays($index)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::transaction(fn () => $rows->chunk(500)->each(fn ($chunk) => DailyChallenge::insert($chunk->all())));
    }

    /**
     * Playable songs with no day today or ahead, the longest off the air first.
     *
     * @param  list<int>  $except
     * @return EloquentCollection<int, Song>
     */
    public static function oldest(string $category, int $count, array $except = []): EloquentCollection
    {
        return Song::playable($category)
            ->whereKeyNot($except)
            ->whereDoesntHave('dailyChallenges', fn ($days) => $days->whereDate('date', '>=', today()))
            ->whereHas('dailyChallenges')
            ->withMax('dailyChallenges as last_aired', 'date')
            ->orderBy('last_aired')
            ->limit($count)
            ->get();
    }

    /**
     * Playable songs of the last days of the schedule, the last one first.
     *
     * @return EloquentCollection<int, Song>
     */
    private static function latest(string $category, int $days): EloquentCollection
    {
        $ids = DailyChallenge::where('category', $category)->upcoming()->orderByDesc('date')->limit($days)->pluck('song_id');
        $order = $ids->flip();

        return Song::playable($category)->whereKey($ids)->get()->sortBy(fn (Song $song) => $order[$song->id])->values();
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
     * days around it. With none without a day, one that aired long ago comes back. When none keeps
     * the distance, the closest fit; null when nothing is left.
     *
     * @param  list<int>  $except  old songs not to bring back again
     * @param  bool  $pull  with none waiting, take one still to come before bringing one back
     */
    public static function replacementFor(DailyChallenge $day, array $except = [], bool $pull = false): ?Song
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

        // Not shuffled: taking the very last day leaves no gap for another song to be moved into.
        if ($candidates->isEmpty() && $pull) {
            $candidates = self::latest($category, 50);
        }

        if ($candidates->isEmpty()) {
            $candidates = self::oldest($category, 50, $except)->shuffle();
        }

        return $candidates->first(fn (Song $song) => ! in_array($key($song), $groups, true) && ! in_array($song->artist, $artists, true))
            ?? $candidates->first(fn (Song $song) => ! in_array($key($song), $groups, true))
            ?? $candidates->first();
    }

    public static function nextAvailableDate(string $category): Carbon
    {
        $lastDate = DailyChallenge::where('category', $category)->max('date');

        return $lastDate ? Carbon::today()->max(Carbon::parse($lastDate)->addDay()) : Carbon::today();
    }
}
