<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Support\ScheduleSpacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:reorder-daily-challenges')]
#[Description('Reorder the songs of future challenges to space out genres and artists')]
class ReorderDailyChallenges extends Command
{
    public function handle(): int
    {
        // Today and the past stay as they are.
        $challenges = DailyChallenge::with('song')->whereDate('date', '>', today())->orderBy('date')->get();
        $songs = ScheduleSpacer::order($challenges->pluck('song'));

        DB::transaction(fn () => $challenges->values()->each(
            fn (DailyChallenge $challenge, int $i) => $challenge->update(['song_id' => $songs[$i]->id]),
        ));

        $this->info("Reordered {$challenges->count()} future challenges.");

        return self::SUCCESS;
    }
}
