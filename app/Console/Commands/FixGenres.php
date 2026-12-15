<?php

namespace App\Console\Commands;

use App\Models\Song;
use App\Support\GenreResolver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:fix-genres')]
#[Description('Give songs marked as "Brazilian" the genre of their artist in config/itunes.php')]
class FixGenres extends Command
{
    public function handle(): int
    {
        $updated = 0;
        $unknown = [];

        foreach (Song::where('genre', 'Brazilian')->get() as $song) {
            $genre = GenreResolver::resolve($song->genre, $song->artist);

            if ($genre === $song->genre) {
                $unknown[] = $song->artist;

                continue;
            }

            $song->update(['genre' => $genre]);
            $updated++;
        }

        $this->info("Updated {$updated} songs. Left as Brazilian: ".count($unknown).'.');

        foreach (array_count_values($unknown) as $artist => $count) {
            $this->line("  {$artist} ({$count})");
        }

        return self::SUCCESS;
    }
}
