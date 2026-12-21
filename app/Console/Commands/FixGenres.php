<?php

namespace App\Console\Commands;

use App\Models\Song;
use App\Support\GenreResolver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:fix-genres')]
#[Description('Give songs marked as "Brazilian" or "Pop" the genre of their artist in config/itunes.php')]
class FixGenres extends Command
{
    public function handle(): int
    {
        $updated = 0;
        $unknown = [];

        foreach (Song::whereIn('genre', ['Brazilian', 'Pop'])->get() as $song) {
            $genre = GenreResolver::resolve($song->genre, $song->artist);

            if ($genre === $song->genre) {
                if ($song->genre === 'Brazilian') {
                    $unknown[] = $song->artist;
                }

                continue;
            }

            $song->update(['genre' => $genre]);
            $updated++;
        }

        $this->info("Updated {$updated} songs. Left as is: ".count($unknown).'.');

        foreach (array_count_values($unknown) as $artist => $count) {
            $this->line("  {$artist} ({$count})");
        }

        return self::SUCCESS;
    }
}
