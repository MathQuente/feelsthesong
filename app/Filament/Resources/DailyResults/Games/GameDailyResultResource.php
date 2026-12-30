<?php

namespace App\Filament\Resources\DailyResults\Games;

use App\Filament\Resources\DailyResults\DailyResultResource;
use App\Models\DailyChallenge;

class GameDailyResultResource extends DailyResultResource
{
    public static function category(): string
    {
        return DailyChallenge::GAMES;
    }

    public static function getPages(): array
    {
        return ['index' => ListGameDailyResults::route('/')];
    }
}
