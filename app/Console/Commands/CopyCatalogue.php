<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('app:copy-catalogue {path : SQLite file to copy from}')]
#[Description('Copy the songs, their uploads and the daily challenges of a SQLite file into an empty database, keeping their ids')]
class CopyCatalogue extends Command
{
    private const SOURCE = 'catalogue_source';

    private const BATCH = 500;

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            $this->error("No file at {$path}.");

            return self::FAILURE;
        }

        if (Song::exists() || DailyChallenge::exists()) {
            $this->error('This database already has songs or daily challenges; nothing was copied.');

            return self::FAILURE;
        }

        config(['database.connections.'.self::SOURCE => ['driver' => 'sqlite', 'database' => $path]]);
        DB::purge(self::SOURCE);

        [$songs, $days] = DB::transaction(function () {
            $counts = [$this->copy('songs'), $this->copy('daily_challenges')];
            // Each row holds a whole clip: few at a time.
            if (Schema::connection(self::SOURCE)->hasTable('song_media')) {
                $this->copy('song_media', 'song_id', 20);
            }
            $this->moveSequences();

            return $counts;
        });

        $this->info("Copied {$songs} songs and {$days} daily challenges.");

        return self::SUCCESS;
    }

    private function copy(string $table, string $key = 'id', int $batch = self::BATCH): int
    {
        $copied = 0;

        DB::connection(self::SOURCE)->table($table)->orderBy($key)->chunk($batch, function ($rows) use ($table, &$copied) {
            DB::table($table)->insert($rows->map(fn (object $row) => (array) $row)->all());
            $copied += $rows->count();
        });

        return $copied;
    }

    /** Postgres does not advance a sequence when the id is given, so the next insert would collide. */
    private function moveSequences(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("select setval(pg_get_serial_sequence('songs', 'id'), coalesce(max(id), 1), max(id) is not null) from songs");
        DB::statement("select setval(pg_get_serial_sequence('daily_challenges', 'id'), coalesce(max(id), 1), max(id) is not null) from daily_challenges");
    }
}
