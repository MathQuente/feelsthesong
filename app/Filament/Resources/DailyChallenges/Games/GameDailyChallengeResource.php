<?php

namespace App\Filament\Resources\DailyChallenges\Games;

use App\Filament\Resources\DailyChallenges\DailyChallengeResource;
use App\Models\DailyChallenge;

class GameDailyChallengeResource extends DailyChallengeResource
{
    public static function category(): string
    {
        return DailyChallenge::GAMES;
    }

    public static function getPages(): array
    {
        return ['index' => ListGameDailyChallenges::route('/')];
    }
}
