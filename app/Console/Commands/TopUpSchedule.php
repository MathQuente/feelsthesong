<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Support\AgendaTopUp;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('app:top-up-schedule {--category= : One mode only} {--dry-run : Look for songs and change nothing} {--force : Look even with days enough}')]
#[Description('Look for new songs for the modes running out of days, and repeat the oldest when none is left')]
class TopUpSchedule extends Command
{
    public function handle(): int
    {
        $asked = (string) $this->option('category');
        $categories = $asked === '' ? DailyChallenge::CATEGORIES : [$asked];

        if (array_diff($categories, DailyChallenge::CATEGORIES) !== []) {
            $this->error("Unknown category {$asked}.");

            return self::FAILURE;
        }

        // A deploy in the middle of a run must not start a second one beside it.
        $ran = Cache::lock('top-up-schedule', 3600)->get(function () use ($categories) {
            foreach ($categories as $category) {
                // Counts only: the titles would give the coming answers away.
                $result = AgendaTopUp::run($category, (bool) $this->option('dry-run'), (bool) $this->option('force'));
                $this->info($result['ran']
                    ? "{$category}: {$result['found']} new songs, {$result['scheduled']} days given, {$result['repeated']} repeated; ".AgendaTopUp::ahead($category).' days ahead.'
                    : "{$category}: ".AgendaTopUp::ahead($category).' days ahead, nothing to do.');
            }

            return true;
        });

        if ($ran === false) {
            $this->warn('Already running.');
        }

        return self::SUCCESS;
    }
}
