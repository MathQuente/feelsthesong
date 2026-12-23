<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ItunesLookup;
use App\Support\VersionPicker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

#[Signature('app:review-versions {--ids= : Only these song ids, comma separated} {--fresh : Forget what was already checked}')]
#[Description('Look for the best known version of each song and write a page to approve the swaps; changes no song')]
class ReviewVersions extends Command
{
    private const QUOTA = 4;

    public function handle(): int
    {
        $state = storage_path('app/versions.json');
        /** @var array<int|string, array<string, mixed>> $checked */
        $checked = File::exists($state) ? (array) json_decode(File::get($state), true) : [];
        $ids = array_filter(explode(',', (string) $this->option('ids')));

        if ($this->option('fresh')) {
            $checked = $ids ? array_diff_key($checked, array_flip($ids)) : [];
        }

        $songs = Song::where('category', DailyChallenge::GENERAL)->where('active', true)->where('itunes_id', '>', 0)
            ->when($ids, fn ($query) => $query->whereKey($ids))
            ->orderBy('artist')->orderBy('title')->get();
        $pending = $songs->reject(fn (Song $song) => isset($checked[$song->id]));
        $failed = 0;

        $this->info("{$pending->count()} of {$songs->count()} songs to check.");

        foreach ($pending as $song) {
            try {
                $checked[$song->id] = $this->check($song);
                File::put($state, (string) json_encode($checked, JSON_UNESCAPED_UNICODE));
                $this->line("{$song->id} {$checked[$song->id]['status']}");
            } catch (Throwable $error) {
                // Not saved, so the next run tries it again.
                $failed++;
                $this->warn("{$song->id} failed: {$error->getMessage()}");
            }
        }

        $this->report($songs, $checked);

        if ($failed > 0) {
            $this->warn("{$failed} songs failed; run the command again to retry them.");
        }

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function check(Song $song): array
    {
        $candidates = VersionPicker::candidates($song, $this->deezer($song));
        ['target' => $target, 'current_rank' => $currentRank, 'live_leads' => $liveLeads] = VersionPicker::target($song, $candidates);
        $result = ['status' => 'unmatched', 'live_leads' => $liveLeads];

        if ($target !== null) {
            $track = VersionPicker::track($song, $this->itunes($song, 'br'), $target)
                ?? VersionPicker::track($song, $this->itunes($song, 'us'), $target);

            if ($track !== null) {
                $result['status'] = VersionPicker::improves($song, $track) ? 'proposed' : 'same';
            }

            if ($result['status'] === 'proposed') {
                $result += [
                    'change' => $this->change($song, $track),
                    'rank' => $target['rank'],
                    'current_rank' => $currentRank,
                    'remaster' => VersionPicker::isRemaster($track),
                    'doubts' => VersionPicker::doubts($song, $track, $target['rank'], $currentRank),
                ];
            }
        }

        // A name still saying "Remastered" is cleaned even when the audio stays.
        if ($result['status'] !== 'proposed' && Song::withoutRemaster($song->title) !== $song->title) {
            $result = ['status' => 'proposed', 'change' => $this->change($song, null), 'doubts' => []] + $result;
        }

        return $result;
    }

    /**
     * The new columns of a song; without a track only the name is cleaned.
     *
     * @param  array<string, mixed>|null  $track
     * @return array<string, mixed>
     */
    private function change(Song $song, ?array $track): array
    {
        $change = [
            'id' => $song->id,
            'old_itunes_id' => $song->itunes_id,
            'title' => Song::withoutRemaster($song->title),
        ];

        if ($track === null) {
            return $change;
        }

        // The title, the artist and the genre of the song stay as they are.
        $new = ItunesLookup::attributes($track);
        // 1900 stands for a date nobody knows.
        $current = $song->releaseYear() ? $song->release_date->toDateString() : $new['release_date'];

        return $change + [
            'itunes_id' => $new['itunes_id'],
            'album' => $new['album'],
            'length' => $new['length'],
            // A compilation may carry its own year: for one recording the older date stands.
            'release_date' => abs($new['length'] - $song->length) <= 3 ? min($new['release_date'], $current) : $new['release_date'],
            'preview_url' => $new['preview_url'],
            'artwork_url' => $new['artwork_url'] ?: $song->artwork_url,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function deezer(Song $song): array
    {
        $artist = preg_split('/\s*(?:,|&|\bfeat\.|\bft\.)\s*/iu', $song->artist)[0] ?? $song->artist;
        $query = VersionPicker::baseTitle($song->title).' '.$artist;

        for ($try = 1; ; $try++) {
            // Deezer allows about 50 requests every 5 seconds.
            Sleep::for(120)->milliseconds();
            $response = Http::timeout(15)->get('https://api.deezer.com/search', ['q' => $query, 'limit' => 50])->throw();
            // Over the quota it answers 200 with an error inside.
            $error = $response->json('error');

            if (! $error) {
                return (array) $response->json('data', []);
            }

            if ($try >= self::QUOTA) {
                throw new \RuntimeException('Deezer: '.($error['message'] ?? 'error'));
            }

            Sleep::for(5)->seconds();
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function itunes(Song $song, string $country): array
    {
        // iTunes limits about 20 requests a minute.
        Sleep::for(3)->seconds();

        return (array) Http::timeout(15)->retry(3, 30000)->get('https://itunes.apple.com/search', [
            'term' => $song->artist.' '.VersionPicker::baseTitle($song->title),
            'entity' => 'song',
            'limit' => 50,
            'country' => $country,
        ])->throw()->json('results', []);
    }

    /**
     * @param  Collection<int, Song>  $songs
     * @param  array<int|string, array<string, mixed>>  $checked
     */
    private function report(Collection $songs, array $checked): void
    {
        $taken = Song::whereNotNull('itunes_id')->pluck('id', 'itunes_id');
        $targets = [];
        $rows = [];

        foreach ($songs as $song) {
            $result = $checked[$song->id] ?? null;

            if (($result['status'] ?? null) !== 'proposed') {
                continue;
            }

            $new = $result['change']['itunes_id'] ?? null;

            // Two rows becoming one recording would be the same answer twice.
            if ($new !== null && (isset($targets[$new]) || ($taken[$new] ?? $song->id) !== $song->id)) {
                $result['doubts'][] = 'duplicata: essa gravação já é outra linha';
            }

            if ($new !== null) {
                $targets[$new] = true;
            }

            $rows[] = $result + [
                'current' => [
                    'title' => $song->title,
                    'artist' => $song->artist,
                    'album' => $song->album,
                    'length' => $song->length,
                    'year' => $song->releaseYear(),
                    'preview_url' => $song->preview_url,
                ],
            ];
        }

        $found = collect($checked)->only($songs->modelKeys());
        $counts = [
            'checked' => $found->count(),
            'proposed' => count($rows),
            'same' => $found->where('status', 'same')->count(),
            'unmatched' => $found->where('status', 'unmatched')->count(),
            'live_leads' => $found->where('live_leads', true)->count(),
        ];

        $path = storage_path('app/versions.html');
        File::put($path, view('versions-report', ['rows' => $rows, 'counts' => $counts])->render());

        $this->info("{$counts['proposed']} proposals, {$counts['same']} already right, {$counts['unmatched']} without a safe match, {$counts['live_leads']} where a live take leads.");
        $this->info("Open {$path}");
    }
}
