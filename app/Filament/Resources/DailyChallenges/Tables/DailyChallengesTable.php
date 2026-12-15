<?php

namespace App\Filament\Resources\DailyChallenges\Tables;

use App\Models\DailyChallenge;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DailyChallengesTable
{
    public static function configure(Table $table, string $category): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('song'))
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label('Dia')->date('d/m/Y')->sortable(),
                TextColumn::make('song.work')->label($category === DailyChallenge::GAMES ? 'Jogo' : 'Anime')->searchable()->limit(30)->visible($category !== DailyChallenge::GENERAL),
                TextColumn::make('song.title')->label('Música')->searchable()->limit(40),
                TextColumn::make('song.artist')->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')->searchable()->limit(30),
                TextColumn::make('released')->label('Situação')->badge()
                    ->state(fn (DailyChallenge $record): string => $record->isReleased() ? 'No ar' : 'Agendado')
                    ->color(fn (string $state): string => $state === 'No ar' ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('released')
                    ->label('Situação')
                    ->placeholder('Todos')
                    ->trueLabel('No ar')
                    ->falseLabel('Agendados')
                    ->queries(
                        true: fn (Builder $query) => $query->scopes(['released']),
                        false: fn (Builder $query) => $query->scopes(['upcoming']),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->recordActions([
                Action::make('listen')
                    ->label('Ouvir')
                    ->icon(Heroicon::OutlinedPlay)
                    ->modalHeading(fn (DailyChallenge $record): string => $record->song->title)
                    ->modalContent(fn (DailyChallenge $record) => view('filament.song-player', ['url' => $record->song->preview_url, 'cover' => $record->song->artwork_url, 'title' => $record->song->artist]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
                EditAction::make()->visible(fn (DailyChallenge $record): bool => ! $record->isReleased()),
                DeleteAction::make()->visible(fn (DailyChallenge $record): bool => ! $record->isReleased()),
            ]);
    }
}
