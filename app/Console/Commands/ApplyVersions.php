<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\PlainText;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

#[Signature('app:apply-versions {file : The approved list} {--dry-run : Only say what would change} {--undo= : Where to write the values being replaced}')]
#[Description('Change the songs of an approved list of versions, keeping their ids, and write a file that reverts it')]
class ApplyVersions extends Command
{
    private const COLUMNS = ['itunes_id', 'album', 'length', 'release_date', 'preview_url', 'artwork_url'];

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $changes = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        $valid = is_array($changes) && $changes !== [] && Validator::make(['changes' => $changes], [
            'changes.*.id' => ['required', 'integer'],
            'changes.*.old_itunes_id' => ['required', 'integer'],
            'changes.*.title' => ['required', 'string', 'max:255'],
            'changes.*.itunes_id' => ['integer'],
            'changes.*.album' => ['nullable', 'string', 'max:255'],
            'changes.*.length' => ['integer'],
            'changes.*.release_date' => ['date'],
            // The page plays and shows these: only Apple's own hosts.
            'changes.*.preview_url' => ['string', 'regex:#^https://[a-z0-9-]+(\.[a-z0-9-]+)*\.(apple|mzstatic)\.com/#i'],
            'changes.*.artwork_url' => ['nullable', 'string', 'regex:#^https://[a-z0-9-]+(\.[a-z0-9-]+)*\.(apple|mzstatic)\.com/#i'],
        ])->passes();

        if (! $valid) {
            $this->error("{$path} is not an approved list.");

            return self::FAILURE;
        }

        $today = DailyChallenge::whereDate('date', today())->pluck('song_id')->flip();
        $ready = [];
        $skipped = ['today' => 0, 'changed' => 0, 'taken' => 0];

        foreach ($changes as $change) {
            $song = Song::whereKey($change['id'])->first();

            if (! $song || $song->itunes_id !== (int) $change['old_itunes_id']
                || Song::withoutRemaster(PlainText::clean($change['title'])) !== Song::withoutRemaster($song->title)) {
                $skipped['changed']++;

                continue;
            }

            if ($today->has($song->id)) {
                $skipped['today']++;

                continue;
            }

            $values = array_intersect_key($change, array_flip([...self::COLUMNS, 'title']));
            // As it will be stored, or the comparisons with what is stored would miss.
            $values['title'] = PlainText::clean($values['title']);

            if ($this->isTaken($song, $values, $ready)) {
                $skipped['taken']++;

                continue;
            }

            $ready[$song->id] = [$song, $values];
        }

        $this->info(count($ready).' songs to change.');
        $this->info("Skipped: {$skipped['today']} in today's challenges, {$skipped['changed']} no longer as reviewed, {$skipped['taken']} already another song.");

        if ($this->option('dry-run') || $ready === [] || ! $this->confirm('Change them?')) {
            return self::SUCCESS;
        }

        $undo = (string) ($this->option('undo') ?: storage_path('app/versions-undo-'.now()->format('Ymd-His').'.json'));
        File::put($undo, (string) json_encode(array_values(array_map(fn (array $entry) => $this->revert(...$entry), $ready)), JSON_UNESCAPED_UNICODE));

        DB::transaction(function () use ($ready) {
            foreach ($ready as [$song, $values]) {
                $song->update($values);
            }
        });

        $this->info("Changed. To revert: php artisan app:apply-versions {$undo}");

        return self::SUCCESS;
    }

    /**
     * One recording, and one name by one artist, may only be one song.
     *
     * @param  array<string, mixed>  $values
     * @param  array<int, array{Song, array<string, mixed>}>  $ready
     */
    private function isTaken(Song $song, array $values, array $ready): bool
    {
        $others = Song::whereKeyNot($song->id);

        if (isset($values['itunes_id']) && (int) $values['itunes_id'] !== $song->itunes_id) {
            $queued = array_column(array_column($ready, 1), 'itunes_id');

            if (in_array($values['itunes_id'], $queued, true) || (clone $others)->where('itunes_id', $values['itunes_id'])->exists()) {
                return true;
            }
        }

        if ($values['title'] === $song->title) {
            return false;
        }

        foreach ($ready as [$other, $queuedValues]) {
            if ($other->artist === $song->artist && $queuedValues['title'] === $values['title']) {
                return true;
            }
        }

        return $others->where('title', $values['title'])->where('artist', $song->artist)->exists();
    }

    /**
     * The same kind of entry, pointing back.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function revert(Song $song, array $values): array
    {
        $old = ['id' => $song->id, 'old_itunes_id' => $values['itunes_id'] ?? $song->itunes_id, 'title' => $song->title];

        foreach (self::COLUMNS as $column) {
            if (array_key_exists($column, $values)) {
                $old[$column] = $song->getRawOriginal($column);
            }
        }

        return $old;
    }
}
