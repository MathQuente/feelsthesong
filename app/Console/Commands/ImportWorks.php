<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ItunesLookup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

#[Signature('app:import-works {category : animes or games}')]
#[Description('Import the curated anime openings or game tracks from database/data')]
class ImportWorks extends Command
{
    private const FILES = [
        DailyChallenge::ANIMES => 'anime_openings.php',
        DailyChallenge::GAMES => 'game_tracks.php',
    ];

    public function handle(): int
    {
        $category = (string) $this->argument('category');

        if (! isset(self::FILES[$category])) {
            $this->error("Unknown category {$category}.");

            return self::FAILURE;
        }

        /** @var list<array<string, mixed>> $tracks */
        $tracks = require database_path('data/'.self::FILES[$category]);
        $imported = 0;

        // The store matters: some tracks only exist outside the default one.
        foreach (collect($tracks)->groupBy('country') as $country => $group) {
            $found = ItunesLookup::tracks($group->pluck('itunes_id'), $country);

            foreach ($group as $entry) {
                $track = $found->get($entry['itunes_id']);

                if (! isset($track['previewUrl'])) {
                    $this->warn("Not available: {$entry['work']}: {$entry['title']}");

                    continue;
                }

                if (Song::where('itunes_id', $entry['itunes_id'])->where('category', '!=', $category)->exists()) {
                    $this->warn("Already in another category: {$entry['work']}: {$entry['title']}");

                    continue;
                }

                // Create only: a song edited in the admin panel is never overwritten.
                $song = Song::firstOrCreate(['itunes_id' => $entry['itunes_id']], [
                    ...ItunesLookup::attributes($track),
                    ...Arr::except($entry, ['country', 'wikidata']),
                    'category' => $category,
                ]);
                $imported += (int) $song->wasRecentlyCreated;
            }
        }

        $this->info("Imported {$imported} tracks.");

        return self::SUCCESS;
    }
}
