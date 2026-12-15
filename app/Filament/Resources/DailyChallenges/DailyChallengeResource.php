<?php

namespace App\Filament\Resources\DailyChallenges;

use App\Filament\Resources\DailyChallenges\Schemas\DailyChallengeForm;
use App\Filament\Resources\DailyChallenges\Tables\DailyChallengesTable;
use App\Models\DailyChallenge;
use BackedEnum;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The days of one mode. Each mode has its own subclass, with its own menu entry, address and list. */
abstract class DailyChallengeResource extends Resource
{
    protected static ?string $model = DailyChallenge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 2;

    /** One of DailyChallenge::CATEGORIES. */
    abstract public static function category(): string;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('category', static::category());
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return static::category().'/days';
    }

    public static function getNavigationGroup(): string
    {
        return DailyChallenge::LABELS[static::category()];
    }

    public static function getNavigationLabel(): string
    {
        return 'Agenda';
    }

    public static function getModelLabel(): string
    {
        return 'dia';
    }

    public static function getPluralModelLabel(): string
    {
        return 'dias';
    }

    // A day that is already on air never changes: players have seen it.
    public static function canEdit(Model $record): bool
    {
        return $record instanceof DailyChallenge && ! $record->isReleased();
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof DailyChallenge && ! $record->isReleased();
    }

    public static function form(Schema $schema): Schema
    {
        return DailyChallengeForm::configure($schema, static::category());
    }

    public static function table(Table $table): Table
    {
        return DailyChallengesTable::configure($table, static::category());
    }
}
