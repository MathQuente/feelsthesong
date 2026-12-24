<?php

namespace App\Console\Commands;

use App\Models\Song;
use App\Support\ArtistMatcher;
use App\Support\GenreResolver;
use App\Support\PlainText;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

#[Signature('app:import-songs {artist?} {--limit=10}')]
#[Description('Import songs from the iTunes Search API for a given artist, or for the term list in config/itunes.php')]
class ImportSongs extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $terms = $this->argument('artist')
            ? [$this->argument('artist')]
            : array_values(array_unique(array_merge(...array_values(config('itunes.import_terms', [])))));

        if (empty($terms)) {
            $this->error('No terms to import. Pass an artist argument or fill "import_terms" in config/itunes.php.');

            return self::FAILURE;
        }

        $total = 0;

        foreach ($terms as $index => $term) {
            $imported = $this->importTerm($term, $limit);
            $total += $imported;

            $this->info("Imported {$imported} songs for \"{$term}\".");

            // iTunes limits ~20 requests/minute, so we pace requests when importing a list.
            if ($index < count($terms) - 1) {
                sleep(3);
            }
        }

        $this->info("Done. Total imported: {$total}.");

        return self::SUCCESS;
    }

    private function importTerm(string $term, int $limit): int
    {
        $response = Http::get('https://itunes.apple.com/search', [
            'term' => $term,
            'media' => 'music',
            'entity' => 'song',
            'limit' => $limit,
        ]);

        if ($response->failed()) {
            $this->warn("Failed to fetch songs for \"{$term}\".");

            return 0;
        }

        $imported = 0;

        foreach ($response->json('results', []) as $track) {
            if (empty($track['previewUrl']) || empty($track['releaseDate'])) {
                continue;
            }

            if (Song::isAlternateVersion($track['trackName'] ?? '', $track['collectionName'] ?? '')) {
                continue;
            }

            if (! ArtistMatcher::matches($term, $track['artistName'])) {
                continue;
            }

            $title = PlainText::clean(Song::withoutRemaster($track['trackName']));
            $artist = PlainText::clean($track['artistName']);

            // The same song comes on every compilation; one copy is one answer.
            $known = Song::whereIn('title', [$title, PlainText::clean($track['trackName'])])->where('artist', $artist)
                ->where(fn ($songs) => $songs->whereNull('itunes_id')->orWhere('itunes_id', '!=', $track['trackId']))->exists();

            if ($known) {
                continue;
            }

            Song::updateOrCreate(
                ['itunes_id' => $track['trackId']],
                [
                    'title' => $title,
                    'artist' => $track['artistName'],
                    'album' => $track['collectionName'] ?? '',
                    'genre' => GenreResolver::resolve($track['primaryGenreName'] ?? '', $track['artistName']),
                    'length' => intdiv($track['trackTimeMillis'] ?? 0, 1000),
                    'release_date' => $track['releaseDate'],
                    'preview_url' => $track['previewUrl'],
                    'artwork_url' => isset($track['artworkUrl100']) ? Song::largeArtwork($track['artworkUrl100']) : null,
                ]
            );

            $imported++;
        }

        return $imported;
    }
}
