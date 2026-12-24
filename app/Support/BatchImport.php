<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns lines of "Artist - Song" into songs of one mode. A batch is a list of rows that
 * are looked up one step at a time, then reviewed, and only then saved.
 *
 * @phpstan-type Row array{line: string, artist: string, title: string, state: string, store: int, deezer: array<int, array<string, mixed>>|null, loose: list<array<string, mixed>>, versions: list<array<string, mixed>>}
 */
class BatchImport
{
    public const MAX = 100;

    private const VERSIONS = 6;

    /** iTunes takes about 20 requests a minute. */
    private const PACE = 3;

    /** @return list<Row> */
    public static function parse(string $text): array
    {
        return array_values(collect(preg_split('/\R/u', $text) ?: [])
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->map(function (string $line) {
                $parts = preg_split('/\s+[-–—]\s+/u', $line, 2) ?: [];
                [$artist, $title] = count($parts) === 2 ? array_map('trim', $parts) : ['', ''];

                return self::row($line, $artist, $title);
            })
            ->all());
    }

    /** @return Row */
    public static function row(string $line, string $artist, string $title): array
    {
        return [
            'line' => $line,
            'artist' => $artist,
            'title' => $title,
            'state' => $artist === '' || $title === '' ? 'invalid' : 'pending',
            'store' => 0,
            'deezer' => null,
            'loose' => [],
            'versions' => [],
        ];
    }

    /**
     * Looks up the next pending row, with one search on iTunes, plus up to two requests for the
     * explicit take when the song comes censored or does not come, if asked to look for it. The
     * import page asks; the schedule that fills itself does not, as nobody reviews what it adds.
     * "paused" means iTunes asked to wait, and the row stays as it was.
     *
     * @param  list<Row>  $rows
     * @return 'more'|'done'|'paused'
     */
    public static function step(array &$rows, string $category, bool $explicit = false): string
    {
        $index = array_find_key($rows, fn (array $row) => $row['state'] === 'pending');

        if ($index === null) {
            return 'done';
        }

        $row = $rows[$index];
        $song = self::wanted($row);

        if ($row['deezer'] === null) {
            try {
                $row['deezer'] = Deezer::search($row['artist'].' '.VersionPicker::baseTitle($row['title']));
            } catch (Throwable) {
                // Without Deezer the song is still found; only the popularity goes unchecked.
                $row['deezer'] = [];
            }
        }

        // Kept at once, so a pause does not ask Deezer again.
        $rows[$index] = $row;
        $stores = ItunesLookup::STORES[$category];

        try {
            self::pace();
            $results = ItunesLookup::results($row['artist'].' '.VersionPicker::baseTitle($row['title']), $stores[$row['store']]);
        } catch (Throwable $problem) {
            if (self::refused($problem)) {
                return 'paused';
            }

            $rows[$index] = [...$row, 'state' => 'failed'];

            return self::left($rows);
        }

        $versions = self::versions($song, $results, $row['deezer'], $category);

        $censored = array_column(array_filter($results, fn (array $track) => ($track['trackExplicitness'] ?? null) === 'cleaned'), 'trackId');

        if ($explicit && ($versions === [] || array_intersect(array_column($versions, 'itunes_id'), $censored) !== [])) {
            try {
                $results = self::uncensored($row['artist'], $row['title'], $results, $stores[0]);
                $versions = self::versions($song, $results, $row['deezer'], $category);
            } catch (Throwable $problem) {
                if (self::refused($problem)) {
                    return 'paused';
                }
                // Otherwise the row goes on with what the search gave.
            }
        }

        if ($versions !== []) {
            $row = [...$row, 'state' => 'ready', 'versions' => $versions, 'deezer' => [], 'loose' => []];
        } else {
            $row['loose'] = array_slice([...$row['loose'], ...self::loose($results, $category)], 0, self::VERSIONS);
            $row['store']++;

            if ($row['store'] >= count($stores)) {
                $row = [...$row, 'state' => $row['loose'] === [] ? 'missing' : 'check', 'versions' => $row['loose'], 'deezer' => [], 'loose' => []];
            }
        }

        $rows[$index] = $row;

        return self::left($rows);
    }

    /** Whether iTunes is asking to wait. */
    private static function refused(Throwable $problem): bool
    {
        return $problem instanceof RequestException && in_array($problem->response->status(), [403, 429], true);
    }

    /**
     * The search results with the explicit takes of the wanted song.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return list<array<string, mixed>>
     */
    private static function uncensored(string $artist, string $title, array $results, string $country): array
    {
        $pace = self::pace(...);
        $theirs = fn (array $track) => VersionPicker::isSameArtist($artist, $track['artistName'] ?? '');
        $ids = collect($results)->filter($theirs)->pluck('artistId')->filter();

        if ($ids->isEmpty()) {
            $ids = collect(ItunesLookup::artistsNamed($artist, $country, $pace))->filter($theirs)->pluck('artistId');
        }

        $base = VersionPicker::baseTitle($title);

        return ItunesLookup::uncensor(
            $results,
            ItunesLookup::explicitTracks($ids->all(), $country, $pace),
            fn (array $track) => VersionPicker::baseTitle($track['trackName']) === $base,
        );
    }

    /**
     * The key of the song each row would repeat: rows already in the catalogue, or earlier
     * in the batch. Worked out when shown and again when saved.
     *
     * @param  list<Row>  $rows
     * @param  array<int, int>  $picks  the chosen version of each row
     * @return array<int, true> by row index
     */
    public static function repeated(array $rows, array $picks, string $category, ?string $work): array
    {
        $chosen = [];

        foreach ($rows as $index => $row) {
            if (in_array($row['state'], ['ready', 'check'], true)) {
                $chosen[$index] = self::version($row, $picks[$index] ?? 0);
            }
        }

        // One recording is one song, in whatever mode it already is.
        $ids = Song::whereIn('itunes_id', array_column($chosen, 'itunes_id'))->pluck('itunes_id')->flip();
        $names = Song::where('category', $category)
            ->when($category !== DailyChallenge::GENERAL, fn ($songs) => $songs->where('work', $work === null ? null : PlainText::clean($work)))
            ->get(['title', 'artist'])
            ->mapWithKeys(fn (Song $song) => [self::name($song->artist, $song->title) => true])
            ->all();
        $seen = [];
        $repeated = [];

        foreach ($chosen as $index => $version) {
            $name = self::name($version['artist'], $version['title']);

            if ($ids->has($version['itunes_id']) || isset($names[$name]) || isset($seen[$version['itunes_id']]) || isset($seen[$name])) {
                $repeated[$index] = true;

                continue;
            }

            // A doubtful row is left unticked, so it does not push a good one out.
            if ($rows[$index]['state'] === 'ready') {
                $seen[$version['itunes_id']] = $seen[$name] = true;
            }
        }

        return $repeated;
    }

    /**
     * Saves the ticked rows, skipping what became repeated since it was shown.
     *
     * @param  list<Row>  $rows
     * @param  array<int, int>  $picks
     * @param  list<int>  $ticked
     * @param  array<string, mixed>  $work  the columns shared by the whole batch of an anime or game
     * @param  array<int, string|null>  $openings
     * @return list<int> the ids of the new songs
     */
    public static function save(array $rows, array $picks, array $ticked, string $category, array $work = [], array $openings = []): array
    {
        return DB::transaction(function () use ($rows, $picks, $ticked, $category, $work, $openings) {
            $repeated = self::repeated($rows, $picks, $category, $work['work'] ?? null);
            $saved = [];
            $seen = [];

            foreach ($ticked as $index) {
                $row = $rows[$index] ?? null;

                if ($row === null || ! in_array($row['state'], ['ready', 'check'], true) || isset($repeated[$index])) {
                    continue;
                }

                $version = self::version($row, $picks[$index] ?? 0);
                $name = self::name($version['artist'], $version['title']);

                if (isset($seen[$version['itunes_id']]) || isset($seen[$name])) {
                    continue;
                }

                $seen[$version['itunes_id']] = $seen[$name] = true;
                $values = [...$version, ...$work, 'category' => $category, 'active' => true];

                if ($category === DailyChallenge::ANIMES && ($openings[$index] ?? null) !== null) {
                    $values['details'] = [...($work['details'] ?? []), 'opening' => $openings[$index]];
                }

                $saved[] = Song::create($values)->id;
            }

            return $saved;
        });
    }

    /**
     * @param  Row  $row
     * @return array<string, mixed>
     */
    public static function version(array $row, int $pick): array
    {
        return $row['versions'][$pick] ?? $row['versions'][0];
    }

    /** @param  Row  $row */
    private static function wanted(array $row): Song
    {
        return new Song(['title' => $row['title'], 'artist' => $row['artist'], 'album' => '']);
    }

    /**
     * The takes of the wanted song in one store, the best known first.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @param  array<int, array<string, mixed>>  $deezer
     * @return list<array<string, mixed>>
     */
    private static function versions(Song $song, array $results, array $deezer, string $category): array
    {
        $tracks = VersionPicker::versions($song, $results);

        if ($tracks === []) {
            return [];
        }

        $target = VersionPicker::target($song, VersionPicker::candidates($song, $deezer))['target'];
        $best = $target === null ? null : VersionPicker::track($song, $results, $target);

        if ($best !== null) {
            $tracks = [$best, ...array_filter($tracks, fn (array $track) => $track['trackId'] !== $best['trackId'])];
        }

        $columns = [];

        foreach (array_slice($tracks, 0, self::VERSIONS) as $i => $track) {
            $columns[] = self::columns($track, $category) + ['compared' => $i === 0 && $best !== null];
        }

        return $columns;
    }

    /**
     * What the store answered when it is not clearly the wanted song, for the person to judge.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return list<array<string, mixed>>
     */
    private static function loose(array $results, string $category): array
    {
        return array_values(collect($results)
            ->filter(fn (array $track) => isset($track['previewUrl'], $track['trackId'], $track['releaseDate'])
                && ! Song::isAlternateVersion((string) ($track['trackName'] ?? ''), (string) ($track['collectionName'] ?? ''), true)
                // A karaoke band is not who was asked for. A sung song on such an album still matches by name.
                && ! preg_match('/karaoke/iu', ($track['artistName'] ?? '').' '.($track['collectionName'] ?? '')))
            ->take(self::VERSIONS)
            ->map(fn (array $track) => self::columns($track, $category) + ['compared' => false])
            ->all());
    }

    /**
     * @param  array<string, mixed>  $track
     * @return array<string, mixed>
     */
    private static function columns(array $track, string $category): array
    {
        $columns = ItunesLookup::attributes($track);

        if ($category === DailyChallenge::GENERAL) {
            $columns['genre'] = GenreResolver::resolve($columns['genre'], $columns['artist']);
        }

        return $columns;
    }

    public static function name(string $artist, string $title): string
    {
        return Str::lower(Str::ascii($artist)).'|'.VersionPicker::baseTitle($title);
    }

    /**
     * @param  list<Row>  $rows
     * @return 'more'|'done'
     */
    private static function left(array $rows): string
    {
        return array_any($rows, fn (array $row) => $row['state'] === 'pending') ? 'more' : 'done';
    }

    /** Waits here, not in the browser, which slows the timers of a tab left in the background. */
    private static function pace(): void
    {
        $wait = (float) cache('itunes-batch-last', 0) + self::PACE - now()->getPreciseTimestamp(3) / 1000;

        if ($wait > 0) {
            Sleep::for((int) ceil($wait * 1000))->milliseconds();
        }

        cache(['itunes-batch-last' => now()->getPreciseTimestamp(3) / 1000], 60);
    }
}
