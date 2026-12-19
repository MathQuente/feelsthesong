<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ScheduleGenerator;
use App\Support\ScheduleSpacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Signature('app:release-daily-challenges {--count=500} {--category=geral} {--dry-run}')]
#[Description('Release random future days as past days, and reshuffle what is left from tomorrow on')]
class ReleaseDailyChallenges extends Command
{
    public function handle(): int
    {
        $category = (string) $this->option('category');
        $count = (int) $this->option('count');

        if (! in_array($category, DailyChallenge::CATEGORIES, true) || $count < 1) {
            $this->error('Pick a known category and a positive count.');

            return self::FAILURE;
        }

        $playable = Song::playable($category)->pluck('id')->flip();
        $future = DailyChallenge::with('song')->where('category', $category)->whereDate('date', '>', today())->get();
        $candidates = $future->filter(fn (DailyChallenge $day) => $playable->has($day->song_id));

        if ($candidates->count() < $count) {
            $this->error("Only {$candidates->count()} playable future days; cannot release {$count}.");

            return self::FAILURE;
        }

        $spacingKey = ScheduleGenerator::spacingKey($category);
        $released = $candidates->shuffle()->take($count);
        $rest = $future->reject(fn (DailyChallenge $day) => $released->contains('id', $day->id));

        $first = DailyChallenge::where('category', $category)->min('date');
        $archiveStart = Carbon::parse($first)->subDays($count);

        $archive = ScheduleSpacer::order($released->pluck('song')->values(), $spacingKey);
        $tail = ScheduleSpacer::order($rest->pluck('song')->values(), $spacingKey);

        $this->info("Releasing {$count} days from {$archiveStart->toDateString()}; {$tail->count()} stay scheduled from tomorrow.");

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $rows = fn ($songs, $start) => $songs->values()->map(fn (Song $song, int $i) => [
            'song_id' => $song->id,
            'category' => $category,
            'date' => $start->copy()->addDays($i)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Future days were never playable, so they can be written again.
        DB::transaction(function () use ($category, $rows, $archive, $archiveStart, $tail) {
            DailyChallenge::where('category', $category)->whereDate('date', '>', today())->delete();

            $rows($archive, $archiveStart)->merge($rows($tail, today()->addDay()))
                ->chunk(500)->each(fn ($chunk) => DailyChallenge::insert($chunk->all()));
        });

        return self::SUCCESS;
    }
}
