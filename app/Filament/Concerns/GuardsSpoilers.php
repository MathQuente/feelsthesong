<?php

namespace App\Filament\Concerns;

use App\Models\DailyChallenge;

/** A page that lists days without naming their songs. */
interface GuardsSpoilers
{
    public function isGuarding(): bool;

    public function isRevealed(DailyChallenge $day): bool;

    public function spoils(DailyChallenge $day): bool;

    public function toggleRevealed(DailyChallenge $day): void;
}
