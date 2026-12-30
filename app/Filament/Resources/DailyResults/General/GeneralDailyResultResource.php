<?php

namespace App\Filament\Resources\DailyResults\General;

use App\Filament\Resources\DailyResults\DailyResultResource;
use App\Models\DailyChallenge;

class GeneralDailyResultResource extends DailyResultResource
{
    public static function category(): string
    {
        return DailyChallenge::GENERAL;
    }

    public static function getPages(): array
    {
        return ['index' => ListGeneralDailyResults::route('/')];
    }
}
