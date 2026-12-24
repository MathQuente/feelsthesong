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
use InvalidArgumentException;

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
                    ->modalDescription(fn (DailyChallenge $record): string => self::consequences($category, [$record->id]))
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
                    ->modalDescription(fn (Collection $records): string => self::consequences($category, $records->modelKeys()))
                    ->action(fn (Collection $records) => self::moveToFirst($category, $records->modelKeys()))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** @param  array<int, int|string>  $dayIds */
    private static function moveToFirst(string $category, array $dayIds): void
    {
        try {
            $result = MoveToFirst::move($category, $dayIds);
        } catch (InvalidArgumentException $problem) {
            Notification::make()->danger()->title($problem->getMessage())->send();

            return;
        } catch (UniqueConstraintViolationException) {
            Notification::make()->danger()->title('A agenda mudou enquanto as músicas eram movidas. Tente de novo.')->send();

            return;
        }

        $leftOut = $result['leftOut'] === 0 ? null : self::count($result['leftOut'], 'ficou de fora', 'ficaram de fora').' (já saiu antes, repetida entre as marcadas, desativada, sem algum dado ou já no ar).';

        if ($result['moved'] === 0) {
            Notification::make()->warning()->title('Nada mudou.')->body($leftOut)->send();

            return;
        }

        Notification::make()->success()
            ->title(self::count($result['moved'], 'música movida', 'músicas movidas').' para antes do primeiro dia.')
            ->body($leftOut)
            ->send();
    }

    /**
     * No song names, so the confirmation spoils nothing.
     *
     * @param  array<int, int|string>  $dayIds
     */
    private static function consequences(string $category, array $dayIds): string
    {
        try {
            $plan = MoveToFirst::plan($category, $dayIds);
        } catch (InvalidArgumentException $problem) {
            return $problem->getMessage();
        }

        if ($plan['start'] === null) {
            return 'Nada vai mudar: a música já saiu em outro dia, está desativada ou sem algum dado.';
        }

        $moved = $plan['moved'];
        $first = $plan['start']->format('d/m/Y');
        $dates = $moved === 1 ? "em {$first}" : "de {$first} a {$plan['start']->copy()->addDays($moved - 1)->format('d/m/Y')}";
        $public = $plan['start']->lte(today());

        return self::count($moved, 'música ganha um dia novo', 'músicas ganham dias novos')." antes do primeiro, {$dates}."
            .($public ? ' Os dias até hoje ficam públicos na hora.' : '')
            .' Os números dos desafios seguintes mudam, e links já compartilhados passam a abrir outro dia.'
            .($plan['end']?->gt(today()) ? " A agenda passa a terminar em {$plan['end']->format('d/m/Y')}." : ' Não sobra nenhum dia à frente.')
            .' Nenhum dia já no ar muda de música.'
            .($public ? ' Não dá para desfazer pelo painel.' : '');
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
