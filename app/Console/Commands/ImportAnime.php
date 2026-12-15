<?php

namespace App\Console\Commands;

use App\Models\Song;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

#[Signature('app:import-anime')]
#[Description('Import the curated anime openings from database/data/anime_openings.php')]
class ImportAnime extends Command
{
    public function handle(): int
    {
        /** @var list<array<string, mixed>> $openings */
        $openings = require database_path('data/anime_openings.php');
        $imported = 0;

        // The store matters: some tracks only exist outside the default one.
        foreach (collect($openings)->groupBy('country') as $country => $group) {
            $tracks = Http::retry(3, 2000)
                ->get('https://itunes.apple.com/lookup', [
                    'id' => $group->pluck('itunes_id')->join(','),
                    'country' => $country,
                ])
                ->throw()
                ->collect('results')
                ->keyBy('trackId');

            foreach ($group as $opening) {
                $track = $tracks->get($opening['itunes_id']);

                if (! isset($track['previewUrl'])) {
                    $this->warn("Not available: {$opening['anime']}: {$opening['title']}");

                    continue;
                }

                if (Song::where('itunes_id', $opening['itunes_id'])->whereNull('anime')->exists()) {
                    $this->warn("Already a general song: {$opening['anime']}: {$opening['title']}");

                    continue;
                }

                Song::updateOrCreate(['itunes_id' => $opening['itunes_id']], [
                    ...Arr::except($opening, 'country'),
                    'album' => $track['collectionName'] ?? '',
                    'genre' => $track['primaryGenreName'] ?? 'Anime',
                    'length' => (int) round(($track['trackTimeMillis'] ?? 0) / 1000),
                    'release_date' => substr($track['releaseDate'] ?? '1900-01-01', 0, 10),
                    'preview_url' => $track['previewUrl'],
                    'artwork_url' => Song::largeArtwork($track['artworkUrl100'] ?? ''),
                ]);
                $imported++;
            }
        }

        $this->info("Imported {$imported} openings.");

        return self::SUCCESS;
    }
}
