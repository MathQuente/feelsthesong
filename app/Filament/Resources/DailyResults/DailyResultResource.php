<?php

namespace App\Filament\Resources\DailyResults;

use App\Filament\Resources\DailyChallenges\Tables\SpoilerColumns;
use App\Models\DailyChallenge;
use App\Support\DailyResults;
use App\Support\RoundJudge;
use BackedEnum;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** How players did on the days on air of one mode. Read only; each mode has its own subclass. */
abstract class DailyResultResource extends Resource
{
    protected static ?string $model = DailyChallenge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 2;

    /** One of DailyChallenge::CATEGORIES. */
    abstract public static function category(): string;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('category', static::category())->scopes(['released']);
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return static::category().'/results';
    }

    public static function getNavigationGroup(): string
    {
        return DailyChallenge::LABELS[static::category()];
    }

    public static function getNavigationLabel(): string
    {
        return 'Resultados';
    }

    public static function getModelLabel(): string
    {
        return 'dia';
    }

    public static function getPluralModelLabel(): string
    {
        return 'dias';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $number = fn (string $name, string $label): TextColumn => TextColumn::make($name)->label($label)->numeric()->alignEnd();

        return $table
            ->modifyQueryUsing(fn (Builder $query, ListDailyResults $livewire) => self::withTotals($query, $livewire->onDay()))
            ->defaultSort('date', 'desc')
            // The numbers come before the names, so a narrow screen shows them without scrolling.
            ->columns([
                TextColumn::make('date')->label('Dia')->date('d/m/Y')->sortable(),
                $number('plays', 'Partidas')->sortable()->weight('bold'),
                $number('wins', 'Acertaram')->weight('bold'),
                TextColumn::make('win_rate')->label('%')->alignEnd()
                    ->formatStateUsing(fn (float|int|string $state): string => round((float) $state).'%')
                    ->placeholder('—')
                    // Days nobody played go last: Postgres and SQLite disagree on where a null sorts.
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw(
                        'results.win_rate '.($direction === 'asc' ? 'asc' : 'desc').' nulls last'
                    )),
                ...SpoilerColumns::song(static::category()),
                ...array_map(fn (int $attempt) => $number("won_{$attempt}", "{$attempt}ª"), range(1, RoundJudge::MAX_ATTEMPTS)),
                $number('lost', 'Erraram'),
            ])
            ->recordActions([SpoilerColumns::reveal()])
            ->emptyStateHeading('Nenhum dia no ar')
            ->emptyStateDescription('Os números aparecem quando o primeiro desafio for publicado.');
    }

    /**
     * @param  Builder<DailyChallenge>  $query
     * @return Builder<DailyChallenge>
     */
    private static function withTotals(Builder $query, ?bool $onDay): Builder
    {
        return $query->with('song')
            ->leftJoinSub(DailyResults::totals(static::category(), $onDay), 'results', 'results.song_id', '=', 'daily_challenges.song_id')
            ->select('daily_challenges.*', 'results.win_rate')
            ->selectRaw('coalesce(results.plays, 0) as plays')
            ->selectRaw('coalesce(results.wins, 0) as wins')
            ->selectRaw('coalesce(results.lost, 0) as lost')
            ->selectRaw('coalesce(results.won_1, 0) as won_1')
            ->selectRaw('coalesce(results.won_2, 0) as won_2')
            ->selectRaw('coalesce(results.won_3, 0) as won_3')
            ->selectRaw('coalesce(results.won_4, 0) as won_4')
            ->selectRaw('coalesce(results.won_5, 0) as won_5')
            ->selectRaw('coalesce(results.won_6, 0) as won_6');
    }
}
