<?php

namespace App\Filament\Resources\Songs\Tables;

use App\Filament\Resources\DailyChallenges\DailyChallengeResource;
use App\Filament\Resources\Songs\SongResource;
use App\Filament\Resources\Songs\WithdrawFromAired;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\BulkDays;
use App\Support\GenreLabel;
use App\Support\OpeningTag;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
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
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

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

                        $future = match (true) {
                            $days === 0 => '',
                            $days === 1 => ' O dia futuro desta música passa para outra: uma ainda sem dia ou, se não houver, uma que saiu há muito tempo.',
                            default => " Os {$days} dias futuros desta música passam para outras: ainda sem dia ou, se não houver, que saíram há muito tempo.",
                        };
                        $search = WithdrawFromAired::days([$record->id]) === 0
                            ? ' Ela também sai da busca.'
                            : ' Sem a chave abaixo, os dias que já saíram ficam com ela, e ela segue na busca.';

                        return 'A música deixa de ser sorteada e agendada.'.$future.$search;
                    })
                    ->schema(fn (Song $record): array => self::withdrawSchema([$record->id]))
                    ->action(function (Song $record, array $data) {
                        $record->update(['active' => false]);
                        Notification::make()->success()->title('Música desativada.')->send();

                        if ($data[WithdrawFromAired::FIELD] ?? false) {
                            WithdrawFromAired::run($record->newCollection([$record]));
                        }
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
                    self::scheduleAction($category),
                    BulkAction::make('deactivate')
                        ->label('Desativar')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->modalDescription('As músicas deixam de ser sorteadas e agendadas, e os dias futuros delas passam para outras. Na busca, só ficam as que estiverem em dias que já saíram.')
                        ->schema(fn (Collection $records): array => self::withdrawSchema($records->modelKeys()))
                        ->action(function (Collection $records, array $data) {
                            // The days on air wait until all are off, so none of the marked ones is picked for them.
                            $records->each->update(['active' => false]);
                            Notification::make()->success()->title("{$records->count()} músicas desativadas.")->send();

                            if ($data[WithdrawFromAired::FIELD] ?? false) {
                                WithdrawFromAired::run($records);
                            }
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

    /**
     * Nothing to choose when none of the songs is on a day on air.
     *
     * @param  array<int, int|string>  $songIds
     * @return list<Toggle>
     */
    private static function withdrawSchema(array $songIds): array
    {
        return WithdrawFromAired::days($songIds) === 0 ? [] : [WithdrawFromAired::toggle()->helperText(WithdrawFromAired::warning($songIds))];
    }

    private static function scheduleAction(string $category): BulkAction
    {
        return BulkAction::make('schedule')
            ->label('Colocar em dias')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->visible(fn (): bool => DailyChallengeResource::canCreate())
            ->modalDescription(fn (Collection $records): string => self::leftOut(BulkDays::pick($category, $records)))
            ->modalSubmitActionLabel('Criar os dias')
            ->schema(function (Collection $records) use ($category): array {
                $count = BulkDays::pick($category, $records)['songs']->count();

                return [
                    Radio::make('position')
                        ->label('Onde')
                        ->options([BulkDays::BEFORE => 'Antes do primeiro dia', BulkDays::AFTER => 'Depois do último dia'])
                        ->descriptions(array_filter([
                            BulkDays::BEFORE => self::period($category, $count, BulkDays::BEFORE),
                            BulkDays::AFTER => self::period($category, $count, BulkDays::AFTER),
                        ]))
                        ->default(BulkDays::BEFORE)
                        ->required(),
                ];
            })
            ->action(function (Collection $records, array $data) use ($category): void {
                $songs = BulkDays::pick($category, $records)['songs'];

                if ($songs->isEmpty()) {
                    Notification::make()->warning()->title('Nenhuma das marcadas pode ganhar um dia.')->send();

                    return;
                }

                try {
                    BulkDays::create($category, $songs, $data['position']);
                } catch (InvalidArgumentException $problem) {
                    Notification::make()->danger()->title($problem->getMessage())->send();

                    return;
                } catch (UniqueConstraintViolationException) {
                    Notification::make()->danger()->title('A agenda mudou enquanto os dias eram criados. Tente de novo.')->send();

                    return;
                }

                Notification::make()->success()->title($songs->count() === 1 ? '1 dia criado.' : "{$songs->count()} dias criados.")->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /** @param  array{songs: Collection<int, Song>, scheduled: int, unplayable: int}  $picked */
    private static function leftOut(array $picked): string
    {
        $out = array_filter([
            $picked['scheduled'] === 0 ? null : $picked['scheduled'].($picked['scheduled'] === 1 ? ' já tem dia' : ' já têm dia'),
            $picked['unplayable'] === 0 ? null : $picked['unplayable'].($picked['unplayable'] === 1 ? ' está desativada ou sem algum dado' : ' estão desativadas ou sem algum dado'),
        ]);

        return $out === [] ? '' : 'Ficam de fora: '.implode(' e ', $out).'.';
    }

    /** How many songs would take which dates. */
    private static function period(string $category, int $count, string $position): ?string
    {
        if ($count === 0) {
            return null;
        }

        try {
            $start = BulkDays::start($category, $count, $position);
        } catch (InvalidArgumentException $problem) {
            return $problem->getMessage();
        }

        $first = $start->format('d/m/Y');

        $dates = $count === 1
            ? "1 música, em {$first}"
            : "{$count} músicas, de {$first} a {$start->copy()->addDays($count - 1)->format('d/m/Y')}";

        return $start->lt(today()) ? "{$dates} (no passado, públicos na hora)" : $dates;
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
