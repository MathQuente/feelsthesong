<?php

namespace App\Filament\Resources\DailyChallenges\Tables;

use App\Filament\Concerns\GuardsSpoilers;
use App\Models\DailyChallenge;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** The song of a day, as every list of days shows it. */
class SpoilerColumns
{
    /** @return list<TextColumn> */
    public static function song(string $category): array
    {
        return [
            TextColumn::make('song.work')->label($category === DailyChallenge::GAMES ? 'Jogo' : 'Anime')->searchable()->limit(30)->formatStateUsing(self::masked(...))->visible($category !== DailyChallenge::GENERAL),
            TextColumn::make('song.title')->label('Música')->searchable()->limit(40)->formatStateUsing(self::masked(...)),
            TextColumn::make('song.artist')->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')->searchable()->limit(30)->formatStateUsing(self::masked(...)),
        ];
    }

    public static function reveal(): Action
    {
        return Action::make('reveal')
            ->label(fn (DailyChallenge $record, GuardsSpoilers $livewire): string => $livewire->isRevealed($record) ? 'Ocultar' : 'Mostrar')
            ->icon(fn (DailyChallenge $record, GuardsSpoilers $livewire): Heroicon => $livewire->isRevealed($record) ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
            ->visible(fn (GuardsSpoilers $livewire): bool => $livewire->isGuarding())
            ->action(fn (DailyChallenge $record, GuardsSpoilers $livewire) => $livewire->toggleRevealed($record));
    }

    private static function masked(?string $state, DailyChallenge $record, GuardsSpoilers $livewire): ?string
    {
        return $livewire->spoils($record) ? '••••••••' : $state;
    }
}
