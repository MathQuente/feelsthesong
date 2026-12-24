<?php

namespace App\Filament\Resources\DailyChallenges\Tables;

use App\Filament\Resources\DailyChallenges\Pages\ListDailyChallenges;
use App\Models\DailyChallenge;
use App\Support\AiredDay;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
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
                TextColumn::make('date')->label('Dia')->date('d/m/Y')->sortable()->toggleable(),
                TextColumn::make('song.work')->label($category === DailyChallenge::GAMES ? 'Jogo' : 'Anime')->searchable()->limit(30)->formatStateUsing(self::masked(...))->visible($category !== DailyChallenge::GENERAL),
                TextColumn::make('song.title')->label('Música')->searchable()->limit(40)->formatStateUsing(self::masked(...)),
                TextColumn::make('song.artist')->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')->searchable()->limit(30)->formatStateUsing(self::masked(...)),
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
                Filter::make('inactive_song')
                    ->label('Música desativada')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('song', fn (Builder $song) => $song->where('active', false))),
            ])
            ->recordActions([
                Action::make('listen')
                    ->label('Ouvir')
                    ->icon(Heroicon::OutlinedPlay)
                    ->visible(fn (DailyChallenge $record, ListDailyChallenges $livewire): bool => ! self::spoils($record, $livewire))
                    ->modalHeading(fn (DailyChallenge $record): string => $record->song->title)
                    ->modalContent(fn (DailyChallenge $record) => view('filament.song-player', ['url' => $record->song->preview_url, 'cover' => $record->song->artwork_url, 'title' => $record->song->artist]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
                Action::make('reveal')
                    ->label(fn (DailyChallenge $record, ListDailyChallenges $livewire): string => in_array($record->id, $livewire->revealed, true) ? 'Ocultar' : 'Mostrar')
                    ->icon(fn (DailyChallenge $record, ListDailyChallenges $livewire): Heroicon => in_array($record->id, $livewire->revealed, true) ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
                    ->visible(fn (ListDailyChallenges $livewire): bool => $livewire->antiSpoiler)
                    ->action(function (DailyChallenge $record, ListDailyChallenges $livewire) {
                        $livewire->revealed = in_array($record->id, $livewire->revealed, true)
                            ? array_values(array_diff($livewire->revealed, [$record->id]))
                            : [...$livewire->revealed, $record->id];
                    }),
                EditAction::make()->using(function (DailyChallenge $record, array $data): DailyChallenge {
                    if ($record->isReleased()) {
                        // The locked date does not come with the form.
                        return AiredDay::put($record->category, $record->date, (int) $data['song_id'], $record);
                    }

                    $record->update($data);

                    return $record;
                }),
                DeleteAction::make()->visible(fn (DailyChallenge $record): bool => ! $record->isReleased()),
            ]);
    }

    private static function spoils(DailyChallenge $record, ListDailyChallenges $livewire): bool
    {
        return $livewire->antiSpoiler && ! in_array($record->id, $livewire->revealed, true);
    }

    private static function masked(?string $state, DailyChallenge $record, ListDailyChallenges $livewire): ?string
    {
        return self::spoils($record, $livewire) ? '••••••••' : $state;
    }
}
