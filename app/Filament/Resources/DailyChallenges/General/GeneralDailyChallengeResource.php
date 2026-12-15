<?php

namespace App\Filament\Resources\DailyChallenges\General;

use App\Filament\Resources\DailyChallenges\DailyChallengeResource;
use App\Models\DailyChallenge;

class GeneralDailyChallengeResource extends DailyChallengeResource
{
    public static function category(): string
    {
        return DailyChallenge::GENERAL;
    }

    public static function getPages(): array
    {
        return ['index' => ListGeneralDailyChallenges::route('/')];
    }
}
