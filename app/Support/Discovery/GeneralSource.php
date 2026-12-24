<?php

namespace App\Support\Discovery;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\Deezer;
use App\Support\VersionPicker;
use Illuminate\Support\Sleep;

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
            ->filter()->keyBy(VersionPicker::fold(...));

        foreach ($known->shuffle()->take(self::ARTISTS) as $artist) {
            Sleep::for(300)->milliseconds();
            $found = Deezer::artist($artist);

            if ($found === null) {
                continue;
            }

            $new = collect(Deezer::related($found['id']))
                ->reject(fn (array $other) => $known->has(VersionPicker::fold($other['name'])))
                ->shuffle()->first();

            foreach (array_filter([$found, $new]) as $who) {
                Sleep::for(300)->milliseconds();

                $lines = collect(Deezer::top($who['id']))
                    ->filter(fn (array $track) => ($track['rank'] ?? 0) >= self::MIN_RANK)
                    ->shuffle()->take(self::PER_ARTIST)
                    ->map(fn (array $track) => "{$who['name']} - {$track['title']}")
                    ->all();

                if ($lines !== []) {
                    yield ['lines' => array_values($lines), 'work' => []];
                }
            }
        }
    }
}
