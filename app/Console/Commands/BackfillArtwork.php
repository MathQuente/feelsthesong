<?php

namespace App\Console\Commands;

use App\Models\Song;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

#[Signature('app:backfill-artwork')]
#[Description('Fill the artwork_url of songs imported before covers were stored')]
class BackfillArtwork extends Command
{
    public function handle(): int
    {
        $updated = 0;
        $failed = 0;

        Song::whereNull('artwork_url')->chunkById(150, function ($songs) use (&$updated, &$failed) {
            $response = Http::retry(3, 5000, throw: false)->get('https://itunes.apple.com/lookup', [
                'id' => $songs->pluck('itunes_id')->join(','),
            ]);

            if ($response->failed()) {
                $failed += $songs->count();
            } else {
                $covers = collect($response->json('results', []))->pluck('artworkUrl100', 'trackId');

                foreach ($songs as $song) {
                    if ($cover = $covers->get($song->itunes_id)) {
                        $song->update(['artwork_url' => Song::largeArtwork($cover)]);
                        $updated++;
                    }
                }
            }

            $this->info("Updated {$updated} songs, {$failed} failed.");

            // iTunes limits ~20 requests/minute.
            sleep(3);
        });

        return self::SUCCESS;
    }
}
