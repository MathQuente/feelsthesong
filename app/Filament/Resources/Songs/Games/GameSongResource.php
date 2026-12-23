<?php

namespace App\Filament\Resources\Songs\Games;

use App\Filament\Resources\Songs\SongResource;
use App\Models\DailyChallenge;

class GameSongResource extends SongResource
{
    public static function category(): string
    {
        return DailyChallenge::GAMES;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGameSongs::route('/'),
            'create' => CreateGameSong::route('/create'),
            'import' => ImportGameSongs::route('/importar'),
            'edit' => EditGameSong::route('/{record}/edit'),
        ];
    }
}
