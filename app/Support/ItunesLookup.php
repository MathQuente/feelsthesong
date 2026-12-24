<?php

namespace App\Support;

use App\Models\DailyChallenge;
use App\Models\Song;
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
            ->get('https://itunes.apple.com/search', ['term' => $term, 'entity' => 'song', 'limit' => 50, 'country' => $country])
            ->throw()
            ->json('results', []);
    }

    /**
     * Songs matching a name, to pick from, keyed "store:track id". A store that does not
     * answer is skipped, and a song found in several stores shows once. Titles in the
     * Latin alphabet come first, since the others are hard to tell apart at a glance.
     * Each store is asked for all it gives, 200: whoever shows them pages them.
     *
     * @param  list<string>  $countries
     * @return array<string, array{title: string, artist: string, album: string, cover: string|null, preview: string, country: string}>
     */
    public static function search(string $term, array $countries): array
    {
        $found = [];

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

                $found[$track['trackId']] = [
                    'key' => "{$country}:{$track['trackId']}",
                    'title' => $track['trackName'],
                    'artist' => $track['artistName'],
                    'album' => $track['collectionName'] ?? '',
                    'cover' => $track['artworkUrl60'] ?? null,
                    'preview' => $track['previewUrl'],
                    'country' => $country,
                ];
            }
        }

        $results = [];

        foreach (collect($found)->sortBy(fn (array $song) => preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $song['title']) ? 1 : 0) as $song) {
            $results[$song['key']] = [
                'title' => $song['title'],
                'artist' => $song['artist'],
                'album' => $song['album'],
                'cover' => $song['cover'],
                'preview' => $song['preview'],
                'country' => $song['country'],
            ];
        }

        return $results;
    }

    /**
     * Like search(), remembered for a while: the form asks again on every redraw.
     *
     * @param  list<string>  $countries
     * @return array<string, array{title: string, artist: string, album: string, cover: string|null, preview: string, country: string}>
     */
    public static function cachedSearch(string $term, array $countries): array
    {
        $key = 'itunes-search:v3:'.md5($term.'|'.implode(',', $countries));

        return Cache::get($key) ?? tap(self::search($term, $countries), fn (array $found) => $found === [] || Cache::put($key, $found, 600));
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
            ->get('https://itunes.apple.com/lookup', ['id' => $chunk->join(','), 'country' => $country])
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
        return [
            'itunes_id' => $track['trackId'],
            'title' => Song::withoutRemaster($track['trackName'] ?? ''),
            'artist' => $track['artistName'] ?? '',
            'album' => $track['collectionName'] ?? '',
            'genre' => $track['primaryGenreName'] ?? 'Soundtrack',
            'length' => (int) round(($track['trackTimeMillis'] ?? 0) / 1000),
            'release_date' => substr($track['releaseDate'] ?? '1900-01-01', 0, 10),
            'preview_url' => $track['previewUrl'] ?? '',
            'artwork_url' => Song::largeArtwork($track['artworkUrl100'] ?? ''),
        ];
    }
}
