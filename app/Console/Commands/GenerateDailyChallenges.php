<?php

namespace App\Console\Commands;

use App\Models\DailyChallenge;
use App\Support\ScheduleGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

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

        if (! in_array($category, DailyChallenge::CATEGORIES, true)) {
            $this->error("Unknown category {$category}.");

            return self::FAILURE;
        }

        try {
            $result = ScheduleGenerator::generate(
                $category,
                $this->option('start') ? Carbon::parse($this->option('start')) : null,
            );
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($result['count'] === 0) {
            $this->info('No unscheduled songs to assign.');

            return self::SUCCESS;
        }

        $this->info("Scheduled {$result['count']} songs starting on {$result['start']->toDateString()}.");

        return self::SUCCESS;
    }
}
