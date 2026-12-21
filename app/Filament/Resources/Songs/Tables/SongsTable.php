<?php

namespace App\Filament\Resources\Songs\Tables;

use App\Filament\Resources\Songs\SongResource;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreLabel;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SongsTable
{
    public static function configure(Table $table, string $category): Table
    {
        $isWork = $category !== DailyChallenge::GENERAL;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('dailyChallenges'))
            ->defaultSort('id', 'desc')
            ->columns([
                IconColumn::make('active')->label('Ativa')->boolean(),
                ImageColumn::make('artwork_url')->label('Capa')->square()->size(40),
                TextColumn::make('title')->label('Título')->searchable()->limit(40)->tooltip(fn (Song $record): string => $record->title),
                TextColumn::make('work')->label($category === DailyChallenge::GAMES ? 'Jogo' : 'Anime')->searchable()->limit(30)->visible($isWork),
                TextColumn::make('artist')->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')->searchable()->limit(30),
                TextColumn::make('genre')->label('Gênero')->formatStateUsing(fn (string $state): string => GenreLabel::for($state))->visible($category === DailyChallenge::GENERAL)->toggleable(),
                TextColumn::make('daily_challenges_count')->label('Dias')->numeric()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('genre')
                    ->label('Gênero')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => Song::where('category', $category)->distinct()->orderBy('genre')->pluck('genre')->mapWithKeys(fn (string $genre) => [$genre => GenreLabel::for($genre)])->sort()->all())
                    ->visible($category === DailyChallenge::GENERAL),
                TernaryFilter::make('active')->label('Ativa')->placeholder('Todas')->trueLabel('Ativas')->falseLabel('Desativadas'),
                Filter::make('unscheduled')
                    ->label('Sem dia marcado')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereDoesntHave('dailyChallenges')),
                Filter::make('incomplete')
                    ->label('Fora do jogo (faltam dados)')
                    ->toggle()
                    // The game ignores a song its own rules reject, so reuse them.
                    ->query(fn (Builder $query) => $query->where('active', true)->whereNotIn('id', Song::playable($category)->select('id'))),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('listen')
                    ->label('Ouvir')
                    ->icon(Heroicon::OutlinedPlay)
                    ->modalHeading(fn (Song $record): string => $record->title)
                    ->modalContent(fn (Song $record) => view('filament.song-player', ['url' => $record->preview_url, 'cover' => $record->artwork_url, 'title' => $record->artist]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
                Action::make('deactivate')
                    ->label('Desativar')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->visible(fn (Song $record): bool => $record->active)
                    ->requiresConfirmation()
                    ->modalDescription(function (Song $record): string {
                        $days = $record->dailyChallenges()->upcoming()->count();

                        return match (true) {
                            $days === 0 => 'A música sai da busca e da agenda.',
                            $days === 1 => 'O dia futuro desta música passa para outra música ainda sem dia. Sem nenhuma sobrando, o dia fica livre.',
                            default => "Os {$days} dias futuros desta música passam para outras músicas ainda sem dia. Os que ficarem sem substituta ficam livres.",
                        };
                    })
                    ->action(function (Song $record) {
                        $record->update(['active' => false]);
                        Notification::make()->success()->title('Música desativada.')->send();
                    }),
                Action::make('activate')
                    ->label('Ativar')
                    ->icon(Heroicon::OutlinedEye)
                    ->visible(fn (Song $record): bool => ! $record->active)
                    ->action(function (Song $record) {
                        $record->update(['active' => true]);
                        Notification::make()->success()->title('Música ativada.')->send();
                    }),
                DeleteAction::make()->before(SongResource::cancelDeleteWhenScheduled(...)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deactivate')
                        ->label('Desativar')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->modalDescription('As músicas saem da busca e da agenda, e os dias futuros delas passam para outras músicas ainda sem dia.')
                        ->action(function (Collection $records) {
                            $records->each->update(['active' => false]);
                            Notification::make()->success()->title("{$records->count()} músicas desativadas.")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('activate')
                        ->label('Ativar')
                        ->icon(Heroicon::OutlinedEye)
                        ->action(function (Collection $records) {
                            $records->each->update(['active' => true]);
                            Notification::make()->success()->title("{$records->count()} músicas ativadas.")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
