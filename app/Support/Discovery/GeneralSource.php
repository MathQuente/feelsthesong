<?php

namespace App\Support\Discovery;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\Deezer;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** The most played songs of artists in the catalogue and of artists Deezer finds alike. */
class GeneralSource implements Source
{
    /** A little above the middle of what the catalogue already has. */
    public const MIN_RANK = 250_000;

    private const ARTISTS = 40;

    private const PER_ARTIST = 2;

    public function batches(): iterable
    {
        $known = Song::where('category', DailyChallenge::GENERAL)->distinct()->pluck('artist')
            ->filter()->keyBy(fn (string $artist) => self::fold($artist));

        foreach ($known->shuffle()->take(self::ARTISTS) as $artist) {
            Sleep::for(300)->milliseconds();
            $found = Deezer::artist($artist);

            // Another artist of a similar name would bring someone else's songs.
            if ($found === null || self::fold($found['name']) !== self::fold($artist)) {
                continue;
            }

            $new = collect(Deezer::related($found['id']))
                ->reject(fn (array $other) => $known->has(self::fold($other['name'])))
                ->shuffle()->first();

            foreach (array_filter([$found, $new]) as $who) {
                Sleep::for(300)->milliseconds();

                $lines = collect(Deezer::top($who['id']))
                    ->filter(fn (array $track) => ($track['rank'] ?? 0) >= self::MIN_RANK
                        && ! Song::isAlternateVersion($track['title'], $track['album']['title'] ?? '', true))
                    ->shuffle()->take(self::PER_ARTIST)
                    ->map(fn (array $track) => "{$who['name']} - {$track['title']}")
                    ->all();

                if ($lines !== []) {
                    yield ['lines' => array_values($lines), 'work' => []];
                }
            }
        }
    }

    private static function fold(string $name): string
    {
        return Str::lower(Str::ascii($name));
    }
}
