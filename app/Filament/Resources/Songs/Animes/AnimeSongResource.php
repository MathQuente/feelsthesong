<?php

namespace App\Filament\Resources\Songs\Animes;

use App\Filament\Resources\Songs\SongResource;
use App\Models\DailyChallenge;

class AnimeSongResource extends SongResource
{
    public static function category(): string
    {
        return DailyChallenge::ANIMES;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnimeSongs::route('/'),
            'create' => CreateAnimeSong::route('/create'),
            'edit' => EditAnimeSong::route('/{record}/edit'),
        ];
    }
}
