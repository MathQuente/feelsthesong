<?php

namespace App\Filament\Resources\DailyResults\Animes;

use App\Filament\Resources\DailyResults\DailyResultResource;
use App\Models\DailyChallenge;

class AnimeDailyResultResource extends DailyResultResource
{
    public static function category(): string
    {
        return DailyChallenge::ANIMES;
    }

    public static function getPages(): array
    {
        return ['index' => ListAnimeDailyResults::route('/')];
    }
}
