<?php

namespace App\Filament\Resources\DailyChallenges\Animes;

use App\Filament\Resources\DailyChallenges\DailyChallengeResource;
use App\Models\DailyChallenge;

class AnimeDailyChallengeResource extends DailyChallengeResource
{
    public static function category(): string
    {
        return DailyChallenge::ANIMES;
    }

    public static function getPages(): array
    {
        return ['index' => ListAnimeDailyChallenges::route('/')];
    }
}
