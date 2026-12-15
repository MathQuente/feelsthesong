<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ScheduleSpacer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:reorder-daily-challenges')]
#[Description('Reorder future challenges, spacing genres and artists and dropping unused songs')]
class ReorderDailyChallenges extends Command
{
    public function handle(): int
    {
        $playable = Song::playable()->pluck('id')->flip();

        // Past days stay as they are. Today only changes if its song is unused.
        $today = DailyChallenge::where('category', DailyChallenge::GENERAL)->whereDate('date', today())->first();
        $keepToday = $today && $playable->has($today->song_id);

        $challenges = DailyChallenge::with('song')
            ->where('category', DailyChallenge::GENERAL)
            ->whereDate('date', $keepToday ? '>' : '>=', today())
            ->orderBy('date')
            ->get();

        $songs = ScheduleSpacer::order(
            $challenges->pluck('song')->filter(fn (Song $song) => $playable->has($song->id))->values(),
        );

        DB::transaction(function () use ($challenges, $songs) {
            foreach ($challenges->values() as $i => $challenge) {
                // Removed songs leave the schedule shorter, so the last days go.
                isset($songs[$i]) ? $challenge->update(['song_id' => $songs[$i]->id]) : $challenge->delete();
            }
        });

        $this->info("Scheduled {$songs->count()} songs; removed ".($challenges->count() - $songs->count()).' unused ones.');

        return self::SUCCESS;
    }
}
