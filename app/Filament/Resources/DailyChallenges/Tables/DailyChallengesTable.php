<?php

namespace App\Filament\Resources\DailyChallenges\Tables;

use App\Filament\Resources\DailyChallenges\Pages\ListDailyChallenges;
use App\Models\DailyChallenge;
use App\Support\AiredDay;
use App\Support\MoveToFirst;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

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
                Action::make('moveToFirst')
                    ->label('Pôr no nº 1')
                    ->icon(Heroicon::OutlinedBarsArrowUp)
                    ->visible(fn (DailyChallenge $record): bool => ! $record->isReleased())
                    ->requiresConfirmation()
                    ->modalDescription(fn (DailyChallenge $record): string => self::consequences(MoveToFirst::plan($category, [$record->id])))
                    ->action(fn (DailyChallenge $record) => self::moveToFirst($category, [$record->id])),
                EditAction::make()->using(function (DailyChallenge $record, array $data): DailyChallenge {
                    if ($record->isReleased()) {
                        // The locked date does not come with the form.
                        return AiredDay::put($record->category, $record->date, (int) $data['song_id'], $record);
                    }

                    $record->update($data);

                    return $record;
                }),
                DeleteAction::make()->visible(fn (DailyChallenge $record): bool => ! $record->isReleased()),
            ])
            ->checkIfRecordIsSelectableUsing(fn (DailyChallenge $record): bool => ! $record->isReleased())
            ->toolbarActions([
                BulkAction::make('moveToFirst')
                    ->label('Pôr no nº 1')
                    ->icon(Heroicon::OutlinedBarsArrowUp)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Collection $records): string => self::consequences(MoveToFirst::plan($category, $records->modelKeys())))
                    ->action(fn (Collection $records) => self::moveToFirst($category, $records->modelKeys()))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** @param  array<int, int|string>  $dayIds */
    private static function moveToFirst(string $category, array $dayIds): void
    {
        try {
            $result = MoveToFirst::move($category, $dayIds);
        } catch (UniqueConstraintViolationException) {
            Notification::make()->danger()->title('A agenda mudou enquanto as músicas eram movidas. Tente de novo.')->send();

            return;
        }

        $leftOut = $result['leftOut'] === 0 ? null : self::count($result['leftOut'], 'ficou de fora', 'ficaram de fora').' (desativada, sem algum dado ou já no ar).';

        if ($result['changes'] === []) {
            Notification::make()->warning()->title('Nada mudou.')->body($leftOut)->send();

            return;
        }

        Notification::make()->success()
            ->title(self::count($result['moved'], 'música movida', 'músicas movidas')." a partir do nº {$result['position']}.")
            ->body($leftOut)
            ->send();
    }

    /**
     * No song names, so the confirmation spoils nothing.
     *
     * @param  array{changes: array<int, int>, moved: int, aired: int, repeats: int, position: int}  $plan
     */
    private static function consequences(array $plan): string
    {
        if ($plan['moved'] === 0) {
            return 'Nada vai mudar: a música está desativada ou sem algum dado.';
        }

        if ($plan['changes'] === []) {
            return 'Nada vai mudar: a agenda já começa assim.';
        }

        $text = self::count($plan['moved'], 'música vai', 'músicas vão')." para o começo da agenda, a partir do nº {$plan['position']}.";

        if ($plan['position'] > 1) {
            $text .= ' Os dias antes dele têm música fora do jogo e não mudam.';
        }

        if ($plan['aired'] === 0) {
            return $text;
        }

        return $text.' '.self::count($plan['aired'], 'dia que já saiu muda', 'dias que já saíram mudam').' de música. O resultado de quem jogou acompanha a música para dias que já passaram; hoje e os seguintes chegam como não jogados, e a sequência pode quebrar.'
            .($plan['repeats'] === 0 ? '' : ' '.self::count($plan['repeats'], 'música que já saiu vai', 'músicas que já saíram vão').' tocar de novo.')
            .' Não dá para desfazer.';
    }

    private static function count(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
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
