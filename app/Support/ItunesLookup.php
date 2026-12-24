<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** The iTunes lookup and the mapping of a track to song columns, shared by the importer and the admin panel. */
class ItunesLookup
{
    /** The stores of each mode: some openings only exist in the Japanese one. */
    public const STORES = [
        DailyChallenge::GENERAL => ['br', 'us'],
        DailyChallenge::ANIMES => ['br', 'us', 'jp'],
        DailyChallenge::GAMES => ['us'],
    ];

    /** Without it a store names the genres in its own language. */
    private const LANGUAGE = 'en_us';

    /** Even in English, the Brazilian store renames these; the app groups by the names of the us store. */
    private const GENRE_NAMES = [
        'Alternative and Latin Rock' => 'Rock y Alternativo',
        'Latin Urban' => 'Urbano latino',
        'Pop in Spanish' => 'Pop Latino',
        'Regional Mexican' => 'Música Mexicana',
        'Salsa and Tropical' => 'Música tropical',
    ];

    /**
     * Reads the track id and the store from an Apple Music link, or a bare id.
     * The link is only parsed, never fetched.
     *
     * @return array{id: int, country: string}|null
     */
    public static function parse(string $input): ?array
    {
        $input = trim($input);

        if (ctype_digit($input)) {
            return ['id' => (int) $input, 'country' => 'us'];
        }

        $url = parse_url($input);

        if (! in_array($url['host'] ?? null, ['music.apple.com', 'itunes.apple.com'], true)) {
            return null;
        }

        parse_str($url['query'] ?? '', $query);
        $track = $query['i'] ?? null;
        $country = explode('/', trim($url['path'] ?? '', '/'))[0];

        if (! is_string($track) || ! ctype_digit($track) || ! preg_match('/^[a-z]{2}$/i', $country)) {
            return null;
        }

        return ['id' => (int) $track, 'country' => strtolower($country)];
    }

    /**
     * The raw songs of one store for a term. One attempt: whoever calls paces and retries.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function results(string $term, string $country): array
    {
        return (array) Http::timeout(10)
            ->get('https://itunes.apple.com/search', ['term' => $term, 'entity' => 'song', 'limit' => 50, 'country' => $country, 'lang' => self::LANGUAGE])
            ->throw()
            ->json('results', []);
    }

    /** How many artists one lookup of explicit tracks takes. */
    private const EXPLICIT_ARTISTS = 3;

    private const TRACK_FIELDS = [
        'trackId', 'trackName', 'artistId', 'artistName', 'collectionName', 'trackExplicitness', 'primaryGenreName',
        'trackTimeMillis', 'releaseDate', 'previewUrl', 'artworkUrl60', 'artworkUrl100',
    ];

    /**
     * The artists a store knows by these words.
     *
     * @param  (\Closure(): void)|null  $pace  called before a real request
     * @return list<array{artistId: int, artistName: string}>
     */
    public static function artistsNamed(string $term, string $country, ?\Closure $pace = null): array
    {
        return Cache::remember('itunes-artists:'.$country.':'.md5($term), 3600, function () use ($term, $country, $pace) {
            $pace && $pace();

            /** @var array<int, array<string, mixed>> $artists */
            $artists = (array) Http::timeout(8)
                ->get('https://itunes.apple.com/search', ['term' => $term, 'entity' => 'musicArtist', 'limit' => self::EXPLICIT_ARTISTS, 'country' => $country])
                ->throw()
                ->json('results', []);

            return array_values(array_map(
                fn (array $artist) => ['artistId' => (int) $artist['artistId'], 'artistName' => (string) $artist['artistName']],
                array_filter($artists, fn (array $artist) => isset($artist['artistId'], $artist['artistName'])),
            ));
        });
    }

    /**
     * The explicit songs of these artists. The search leaves them out, even when asked for them;
     * the lookup of an artist still gives them, up to 200 of each.
     *
     * @param  array<int, mixed>  $artistIds  the likeliest first: only the first few are asked for
     * @param  (\Closure(): void)|null  $pace  called before a real request
     * @return list<array<string, mixed>>
     */
    public static function explicitTracks(array $artistIds, string $country, ?\Closure $pace = null): array
    {
        $artistIds = array_slice(array_unique(array_map(intval(...), $artistIds)), 0, self::EXPLICIT_ARTISTS);

        if ($artistIds === []) {
            return [];
        }

        // In one order, so the same artists are not asked for twice.
        sort($artistIds);
        $ids = implode(',', $artistIds);

        return Cache::remember("itunes-explicit:{$country}:{$ids}", 3600, function () use ($ids, $country, $pace) {
            $pace && $pace();

            /** @var array<int, array<string, mixed>> $tracks */
            // The first ask for an artist takes several seconds: the store has to gather it.
            $tracks = (array) Http::timeout(15)
                ->get('https://itunes.apple.com/lookup', ['id' => $ids, 'entity' => 'song', 'limit' => 200, 'country' => $country, 'lang' => self::LANGUAGE])
                ->throw()
                ->json('results', []);

            return array_values(array_map(
                // The store it was read from: the id is picked and fetched there.
                fn (array $track) => [...Arr::only($track, self::TRACK_FIELDS), 'country' => $country],
                array_filter($tracks, fn (array $track) => ($track['trackExplicitness'] ?? null) === 'explicit'
                    && isset($track['trackId'], $track['trackName'], $track['artistId'], $track['previewUrl'])
                    && ! Song::isAlternateVersion((string) $track['trackName'], (string) ($track['collectionName'] ?? ''), true)),
            ));
        });
    }

    /**
     * Puts each explicit track in the place of its censored take, which its "replaces" then
     * names, adds the wanted ones the search did not show at all, and lists the wanted ones first.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @param  list<array<string, mixed>>  $explicit
     * @param  \Closure(array<string, mixed>): bool  $wanted
     * @return list<array<string, mixed>>
     */
    public static function uncensor(array $results, array $explicit, \Closure $wanted): array
    {
        $song = fn (array $track): string => ($track['artistId'] ?? '').'|'.VersionPicker::fold(Song::withoutRemaster($track['trackName'] ?? ''));
        $album = fn (array $track): string => $song($track).'|'.VersionPicker::fold($track['collectionName'] ?? '');
        $takes = [];

        foreach ($explicit as $track) {
            $takes[$song($track)][] = $track;
        }

        $merged = [];

        foreach ($results as $track) {
            $twins = ($track['trackExplicitness'] ?? null) === 'cleaned' ? $takes[$song($track)] ?? [] : [];

            if ($twins !== []) {
                $twin = array_find($twins, fn (array $twin) => $album($twin) === $album($track)) ?? $twins[0];
                // Two censored takes may give way to one explicit: both ids are kept.
                $replaced = [...$merged[$twin['trackId']]['replaces'] ?? [], $track['trackId']];
                $merged[$twin['trackId']] = [...$twin, 'replaces' => $replaced];

                continue;
            }

            $merged[$track['trackId']] ??= $track;
        }

        $shown = [];

        foreach ($merged as $track) {
            if (($track['trackExplicitness'] ?? null) === 'explicit') {
                $shown[$album($track)] = true;
            }
        }

        $hidden = [];

        foreach ($explicit as $track) {
            if (! isset($shown[$album($track)]) && $wanted($track)) {
                $hidden[$album($track)] ??= $track;
            }
        }

        $first = [];
        $rest = [];

        foreach ([...array_values($hidden), ...array_values($merged)] as $track) {
            if (($track['trackExplicitness'] ?? null) === 'explicit' && $wanted($track)) {
                $first[] = $track;
            } else {
                $rest[] = $track;
            }
        }

        return [...$first, ...$rest];
    }

    /**
     * Songs matching a name, to pick from, keyed "store:track id". A store that does not
     * answer is skipped, and a song found in several stores shows once. Titles in the
     * Latin alphabet come first, since the others are hard to tell apart at a glance.
     * Each store is asked for all it gives, 200: whoever shows them pages them.
     *
     * @param  list<string>  $countries
     * @return array<string, array{title: string, artist: string, album: string, cover: string|null, preview: string, country: string, explicit: bool, replaces: list<int>}>
     */
    public static function search(string $term, array $countries): array
    {
        return self::find($term, $countries)[0];
    }

    /**
     * @param  list<string>  $countries
     * @return array{0: array<string, array{title: string, artist: string, album: string, cover: string|null, preview: string, country: string, explicit: bool, replaces: list<int>}>, 1: bool} the songs, and whether the explicit ones could be looked for
     */
    private static function find(string $term, array $countries): array
    {
        $found = [];
        $complete = true;

        foreach ($countries as $country) {
            try {
                $results = Http::timeout(8)
                    ->get('https://itunes.apple.com/search', ['term' => $term, 'entity' => 'song', 'limit' => 200, 'country' => $country])
                    ->throw()
                    ->collect('results');
            } catch (Throwable) {
                continue;
            }

            foreach ($results as $track) {
                // Without an audio preview the game could not use it.
                if (! isset($track['previewUrl']) || isset($found[$track['trackId']])) {
                    continue;
                }

                $found[$track['trackId']] = [...$track, 'country' => $country];
            }
        }

        try {
            $found = self::withExplicit($term, $countries[0], $found, $complete);
        } catch (Throwable) {
            $complete = false;
        }

        $results = [];

        foreach (collect($found)->sortBy(fn (array $track) => preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $track['trackName']) ? 1 : 0) as $track) {
            $country = $track['country'];
            $results["{$country}:{$track['trackId']}"] = [
                'title' => $track['trackName'],
                'artist' => $track['artistName'],
                'album' => $track['collectionName'] ?? '',
                'cover' => $track['artworkUrl60'] ?? null,
                'preview' => $track['previewUrl'],
                'country' => $country,
                'explicit' => ($track['trackExplicitness'] ?? null) === 'explicit',
                'replaces' => $track['replaces'] ?? [],
            ];
        }

        return [$results, $complete];
    }

    /**
     * The results with the explicit songs of the artists the term is about. Only the artists
     * it names, or whose censored song it names, are looked up.
     *
     * @param  array<int, array<string, mixed>>  $found
     * @param  bool  $complete  turned false when the artists could not be searched for
     * @return array<int, array<string, mixed>>
     */
    private static function withExplicit(string $term, string $country, array $found, bool &$complete): array
    {
        $words = self::words($term);
        $named = fn (string $name) => self::words($name) !== [] && array_diff(self::words($name), $words) === [];
        $about = fn (array $track) => isset($track['artistId']);

        // Every word typed must start a word of the artist or the title: "matue ken" finds "Kenny G".
        $wanted = function (array $track) use ($words): bool {
            $text = ' '.implode(' ', self::words(($track['artistName'] ?? '').' '.($track['trackName'] ?? '')));

            return array_all($words, fn (string $word) => str_contains($text, " {$word}"));
        };

        // The censored song typed first: artists named like it would take its place.
        $censored = collect($found)->filter($about)->filter(fn (array $track) => ($track['trackExplicitness'] ?? null) === 'cleaned' && $wanted($track));
        // Without this search the artists already in the results can still be looked up.
        try {
            $searched = self::artistsNamed($term, $country);
        } catch (Throwable) {
            [$searched, $complete] = [[], false];
        }

        $artists = $censored->pluck('artistId')
            ->concat(collect($searched)->filter(fn (array $artist) => $named($artist['artistName']))->pluck('artistId'))
            ->concat(collect($found)->filter($about)->filter(fn (array $track) => $named($track['artistName']))->pluck('artistId'))
            ->unique()->all();

        return self::uncensor($found, self::explicitTracks($artists, $country), $wanted);
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return preg_split('/ /', VersionPicker::fold($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Like search(), remembered for a while: the form asks again on every redraw.
     *
     * @param  list<string>  $countries
     * @return array<string, array{title: string, artist: string, album: string, cover: string|null, preview: string, country: string, explicit: bool, replaces: list<int>}>
     */
    public static function cachedSearch(string $term, array $countries): array
    {
        $key = 'itunes-search:v4:'.md5($term.'|'.implode(',', $countries));

        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        [$found, $complete] = self::find($term, $countries);

        // An incomplete list is kept only long enough not to ask again on every redraw.
        if ($found !== []) {
            Cache::put($key, $found, $complete ? 600 : 60);
        }

        return $found;
    }

    /**
     * The song columns for one track of a store, or null when the store does not
     * have it, has no audio for it, or does not answer.
     *
     * @return array<string, mixed>|null
     */
    public static function attributesFor(int $id, string $country): ?array
    {
        try {
            $track = self::tracks([$id], $country)->get($id);
        } catch (Throwable) {
            return null;
        }

        return isset($track['previewUrl']) ? self::attributes($track) : null;
    }

    /**
     * The tracks the store knows, keyed by track id. The lookup answers only
     * part of a very long list, so the ids go in batches.
     *
     * @param  Collection<int, int|string>|list<int|string>  $ids
     * @return Collection<int|string, array<string, mixed>>
     */
    public static function tracks(Collection|array $ids, string $country): Collection
    {
        return collect($ids)->chunk(50)->flatMap(fn (Collection $chunk) => Http::retry(3, 2000)
            ->get('https://itunes.apple.com/lookup', ['id' => $chunk->join(','), 'country' => $country, 'lang' => self::LANGUAGE])
            ->throw()
            ->collect('results'))
            ->keyBy('trackId');
    }

    /**
     * @param  array<string, mixed>  $track
     * @return array<string, mixed>
     */
    public static function attributes(array $track): array
    {
        $genre = $track['primaryGenreName'] ?? 'Soundtrack';

        return [
            'itunes_id' => $track['trackId'],
            'title' => Song::withoutRemaster($track['trackName'] ?? ''),
            'artist' => $track['artistName'] ?? '',
            'album' => $track['collectionName'] ?? '',
            'genre' => GenreResolver::ofWorld(self::GENRE_NAMES[$genre] ?? $genre, $track['artistName'] ?? ''),
            'length' => (int) round(($track['trackTimeMillis'] ?? 0) / 1000),
            'release_date' => substr($track['releaseDate'] ?? '1900-01-01', 0, 10),
            'preview_url' => $track['previewUrl'] ?? '',
            'artwork_url' => Song::largeArtwork($track['artworkUrl100'] ?? ''),
        ];
    }
}
