<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ScheduleSpacer;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:generate-daily-challenges {--start=} {--category=geral}')]
#[Description('Shuffle unscheduled songs and assign one per day to daily_challenges, spacing out genres and artists')]
class GenerateDailyChallenges extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $category = (string) $this->option('category');

        if (! in_array($category, [DailyChallenge::GENERAL, DailyChallenge::ANIMES], true)) {
            $this->error("Unknown category {$category}.");

            return self::FAILURE;
        }

        $songs = Song::playable($category)->whereDoesntHave('dailyChallenges')->get();

        if ($songs->isEmpty()) {
            $this->info('No unscheduled songs to assign.');

            return self::SUCCESS;
        }

        // Openings have no genre worth spacing; keep each franchise apart instead.
        $ordered = ScheduleSpacer::order($songs, $category === DailyChallenge::ANIMES
            ? fn (Song $song) => (string) ($song->franchise ?? $song->anime)
            : null);

        $startDate = $this->option('start')
            ? Carbon::parse($this->option('start'))
            : $this->nextAvailableDate($category);

        if (DailyChallenge::where('category', $category)->whereDate('date', '>=', $startDate)->exists()) {
            $this->error("There are challenges on or after {$startDate->toDateString()}. Pick a later --start.");

            return self::FAILURE;
        }

        $rows = $ordered->values()->map(fn (Song $song, int $index) => [
            'song_id' => $song->id,
            'category' => $category,
            'date' => $startDate->copy()->addDays($index)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::transaction(fn () => $rows->chunk(500)->each(fn ($chunk) => DailyChallenge::insert($chunk->all())));

        $this->info("Scheduled {$rows->count()} songs starting on {$startDate->toDateString()}.");

        return self::SUCCESS;
    }

    private function nextAvailableDate(string $category): Carbon
    {
        $lastDate = DailyChallenge::where('category', $category)->max('date');

        return $lastDate ? Carbon::today()->max(Carbon::parse($lastDate)->addDay()) : Carbon::today();
    }
}
