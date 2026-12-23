<?php

namespace App\Filament\Resources\Songs\General;

use App\Filament\Resources\Songs\SongResource;
use App\Models\DailyChallenge;

class GeneralSongResource extends SongResource
{
    public static function category(): string
    {
        return DailyChallenge::GENERAL;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGeneralSongs::route('/'),
            'create' => CreateGeneralSong::route('/create'),
            'import' => ImportGeneralSongs::route('/importar'),
            'edit' => EditGeneralSong::route('/{record}/edit'),
        ];
    }
}
