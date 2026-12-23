<?php

namespace App\Filament\Resources\Songs\Tables;

use App\Filament\Resources\Songs\SongResource;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreLabel;
use App\Support\OpeningTag;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class SongsTable
{
    public static function configure(Table $table, string $category): Table
    {
        $isWork = $category !== DailyChallenge::GENERAL;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount('dailyChallenges')
                ->withMin(['dailyChallenges as next_day' => fn (Builder $days) => $days->whereDate('date', '>=', today())], 'date')
                ->withMax(['dailyChallenges as last_day' => fn (Builder $days) => $days->whereDate('date', '<', today())], 'date'))
            ->defaultSort('id', 'desc')
            ->columns([
                IconColumn::make('active')->label('Ativa')->boolean(),
                ImageColumn::make('artwork_url')->label('Capa')->square()->size(40)
                    // An uploaded cover is a path of this site, which the column would look for on disk.
                    ->state(fn (Song $record): ?string => $record->artwork_url ? url($record->artwork_url) : null),
                TextColumn::make('title')->label('Título')->searchable()->limit(40)->tooltip(fn (Song $record): string => $record->title)
                    ->description(fn (Song $record): ?string => $record->auto_added_at ? 'Entrou sozinha em '.$record->auto_added_at->format('d/m/y') : null),
                TextColumn::make('work')->label($category === DailyChallenge::GAMES ? 'Jogo' : 'Anime')->searchable()->limit(30)->visible($isWork),
                TextColumn::make('artist')->label($category === DailyChallenge::GAMES ? 'Compositor' : 'Artista')->searchable()->limit(30),
                TextColumn::make('opening_type')
                    ->label('Tipo')
                    ->state(fn (Song $record): ?string => OpeningTag::TYPES[OpeningTag::split($record->details['opening'] ?? null)['opening_type']] ?? null)
                    ->placeholder('—')
                    ->visible($category === DailyChallenge::ANIMES),
                TextColumn::make('genre')->label('Gênero')->formatStateUsing(fn (string $state): string => GenreLabel::for($state))->visible($category === DailyChallenge::GENERAL)->toggleable(),
                TextColumn::make('agenda')
                    ->label('Agenda')
                    ->state(fn (Song $record): string => self::agenda($record)[0])
                    ->badge()
                    ->color(fn (Song $record): string => self::agenda($record)[1])
                    ->description(fn (Song $record): ?string => $record->daily_challenges_count > 1 ? "{$record->daily_challenges_count} dias ao todo" : null)
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw($direction === 'desc' ? 'next_day desc nulls last' : 'next_day asc nulls last'))
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('genre')
                    ->label('Gênero')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => Song::where('category', $category)->distinct()->orderBy('genre')->pluck('genre')->mapWithKeys(fn (string $genre) => [$genre => GenreLabel::for($genre)])->sort()->all())
                    ->visible($category === DailyChallenge::GENERAL),
                SelectFilter::make('opening_type')
                    ->label('Tipo')
                    ->options(OpeningTag::TYPES)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $songs, string $type) => $songs->where('details->opening', 'like', "{$type}%")))
                    ->visible($category === DailyChallenge::ANIMES),
                TernaryFilter::make('active')->label('Ativa')->placeholder('Todas')->trueLabel('Ativas')->falseLabel('Desativadas'),
                Filter::make('automatic')
                    ->label('Entraram sozinhas')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('auto_added_at')),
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
                EditAction::make()->iconButton()->tooltip('Editar'),
                Action::make('listen')
                    ->label('Ouvir')
                    ->icon(new HtmlString(view('filament.icons.headphones')->render()))
                    ->iconButton()
                    ->tooltip('Ouvir')
                    ->modalHeading(fn (Song $record): string => $record->title)
                    ->modalContent(fn (Song $record) => view('filament.song-player', ['url' => $record->preview_url, 'cover' => $record->artwork_url, 'title' => $record->artist]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
                Action::make('deactivate')
                    ->label('Desativar')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->iconButton()
                    ->tooltip('Desativar')
                    ->visible(fn (Song $record): bool => $record->active)
                    ->requiresConfirmation()
                    ->modalDescription(function (Song $record): string {
                        $days = $record->dailyChallenges()->upcoming()->count();

                        return match (true) {
                            $days === 0 => 'A música sai da busca e da agenda.',
                            $days === 1 => 'O dia futuro desta música passa para outra: uma ainda sem dia ou, se não houver, uma que saiu há muito tempo.',
                            default => "Os {$days} dias futuros desta música passam para outras: ainda sem dia ou, se não houver, que saíram há muito tempo.",
                        };
                    })
                    ->action(function (Song $record) {
                        $record->update(['active' => false]);
                        Notification::make()->success()->title('Música desativada.')->send();
                    }),
                Action::make('activate')
                    ->label('Ativar')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Ativar')
                    ->visible(fn (Song $record): bool => ! $record->active)
                    ->action(function (Song $record) {
                        $record->update(['active' => true]);
                        Notification::make()->success()->title('Música ativada.')->send();
                    }),
                DeleteAction::make()->iconButton()->tooltip('Excluir')->before(SongResource::cancelDeleteWhenScheduled(...)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deactivate')
                        ->label('Desativar')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->modalDescription('As músicas saem da busca e da agenda, e os dias futuros delas passam para outras músicas.')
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

    /** @return array{string, string} label and badge colour */
    private static function agenda(Song $song): array
    {
        $day = fn (string $date): string => Carbon::parse($date)->format('d/m/y');

        return match (true) {
            $song->next_day !== null => [Carbon::parse($song->next_day)->isToday() ? 'Hoje' : "Sai em {$day($song->next_day)}", 'info'],
            $song->last_day !== null => ["Saiu em {$day($song->last_day)}", 'gray'],
            default => ['Sem dia', 'warning'],
        };
    }
}
