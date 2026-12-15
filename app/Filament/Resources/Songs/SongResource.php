<?php

namespace App\Filament\Resources\Songs;

use App\Filament\Resources\Songs\Schemas\SongForm;
use App\Filament\Resources\Songs\Tables\SongsTable;
use App\Models\DailyChallenge;
use App\Models\Song;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The songs of one mode. Each mode (animes, games, geral) has its own subclass,
 * so each one gets its own menu entry, address, list and form.
 */
abstract class SongResource extends Resource
{
    protected static ?string $model = Song::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMusicalNote;

    protected static ?int $navigationSort = 1;

    /** One of DailyChallenge::CATEGORIES. */
    abstract public static function category(): string;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('category', static::category());
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return static::category().'/songs';
    }

    public static function getNavigationGroup(): string
    {
        return DailyChallenge::LABELS[static::category()];
    }

    public static function getNavigationLabel(): string
    {
        return 'Músicas';
    }

    public static function getModelLabel(): string
    {
        return 'música';
    }

    public static function getPluralModelLabel(): string
    {
        return 'músicas';
    }

    /** A song with a day cannot go: the day would lose its song. */
    public static function cancelDeleteWhenScheduled(DeleteAction $action, Song $record): void
    {
        if ($record->dailyChallenges()->exists()) {
            Notification::make()->danger()->title('Esta música tem dia marcado.')->body('Troque a música do dia na Agenda antes de apagar.')->send();
            $action->cancel();
        }
    }

    public static function form(Schema $schema): Schema
    {
        return SongForm::configure($schema, static::category());
    }

    public static function table(Table $table): Table
    {
        return SongsTable::configure($table, static::category());
    }
}
