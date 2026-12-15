<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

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
            // The lookup answers only part of a very long list of ids.
            $found = $group->pluck('itunes_id')->chunk(50)->flatMap(fn ($ids) => Http::retry(3, 2000)
                ->get('https://itunes.apple.com/lookup', ['id' => $ids->join(','), 'country' => $country])
                ->throw()
                ->collect('results'))
                ->keyBy('trackId');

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

                Song::updateOrCreate(['itunes_id' => $entry['itunes_id']], [
                    ...Arr::except($entry, ['country', 'wikidata']),
                    'category' => $category,
                    'album' => $track['collectionName'] ?? '',
                    'genre' => $track['primaryGenreName'] ?? 'Soundtrack',
                    'length' => (int) round(($track['trackTimeMillis'] ?? 0) / 1000),
                    'release_date' => substr($track['releaseDate'] ?? '1900-01-01', 0, 10),
                    'preview_url' => $track['previewUrl'],
                    'artwork_url' => Song::largeArtwork($track['artworkUrl100'] ?? ''),
                ]);
                $imported++;
            }
        }

        $this->info("Imported {$imported} tracks.");

        return self::SUCCESS;
    }
}
