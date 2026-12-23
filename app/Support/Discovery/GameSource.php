<?php

namespace App\Support\Discovery;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ArtistMatcher;
use App\Support\ItunesLookup;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** Other tracks of the official soundtracks of games already in the catalogue. */
class GameSource implements Source
{
    private const PER_GAME = 2;

    /** How many refusals of iTunes one run sits out before leaving the rest for the next day. */
    private const PAUSES = 3;

    public function batches(): iterable
    {
        $games = Song::where('category', DailyChallenge::GAMES)->where('active', true)->whereNotNull('work')->get()->groupBy('work')->shuffle();

        $pauses = 0;

        foreach ($games as $songs) {
            /** @var Song $sample */
            $sample = $songs->first();
            $composers = $songs->pluck('artist')->filter()->map(fn (string $artist) => preg_split('/\s*(?:,|&)\s*/u', $artist)[0] ?? $artist)->unique();
            // The name followed by what a soundtrack is called: a sequel or a cover album has something else there.
            $official = '/(?<!\pL)'.preg_quote((string) $sample->work, '/').'\s*[(\[:\-–]?\s*(?:the\s+)?(?:original|official|soundtrack|video ?game|game)/iu';

            // iTunes limits about 20 requests a minute.
            Sleep::for(3)->seconds();

            try {
                $tracks = ItunesLookup::results("{$sample->work} soundtrack", 'us');
            } catch (RequestException $refusal) {
                // Too many searches: iTunes answers again after a while.
                if (! in_array($refusal->response->status(), [403, 429], true)) {
                    throw $refusal;
                }

                if (++$pauses > self::PAUSES) {
                    return;
                }

                Sleep::for(60)->seconds();

                continue;
            }

            $lines = collect($tracks)
                ->filter(fn (array $track) => isset($track['trackName'], $track['artistName'], $track['collectionName'])
                    && preg_match($official, $track['collectionName'])
                    && ! Song::isAlternateVersion($track['trackName'], $track['collectionName'], true)
                    && $composers->contains(fn (string $composer) => ArtistMatcher::matches($composer, $track['artistName'])))
                ->unique(fn (array $track) => Str::lower($track['trackName']))
                ->shuffle()->take(self::PER_GAME)
                ->map(fn (array $track) => "{$track['artistName']} - {$track['trackName']}")
                ->all();

            if ($lines !== []) {
                yield ['lines' => array_values($lines), 'work' => WorkColumns::of($sample)];
            }
        }
    }
}
