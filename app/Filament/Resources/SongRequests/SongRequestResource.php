<?php

namespace App\Filament\Resources\SongRequests;

use App\Models\DailyChallenge;
use App\Models\SongRequest;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * What visitors asked for. Their text is only ever a table cell, which Filament escapes: keep it out
 * of HTML columns, notifications and headings.
 */
class SongRequestResource extends Resource
{
    protected static ?string $model = SongRequest::class;

    /** A pasted link has no spaces to wrap at, and would push the buttons off the screen. */
    private const BREAKABLE = ['style' => 'overflow-wrap: anywhere'];

    protected static ?string $slug = 'pedidos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): string
    {
        return DailyChallenge::LABELS[DailyChallenge::GENERAL];
    }

    public static function getNavigationLabel(): string
    {
        return 'Pedidos';
    }

    public static function getModelLabel(): string
    {
        return 'pedido';
    }

    public static function getPluralModelLabel(): string
    {
        return 'pedidos';
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = SongRequest::where('status', SongRequest::NEW)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Recebido')->dateTime('d/m H:i')->sortable(),
                TextColumn::make('category')->label('Modo')->formatStateUsing(fn (string $state): string => DailyChallenge::LABELS[$state] ?? $state),
                TextColumn::make('title')->label('Música ou obra')->weight('bold')->wrap()->extraAttributes(self::BREAKABLE)->searchable(),
                TextColumn::make('detail')->label('Detalhe')->wrap()->extraAttributes(self::BREAKABLE)->searchable()->placeholder('—'),
                TextColumn::make('note')->label('Observação')->wrap()->extraAttributes(self::BREAKABLE)->searchable()->placeholder('—'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (string $state): string => SongRequest::STATUSES[$state] ?? $state)
                    ->visible(fn (ListSongRequests $livewire): bool => $livewire->activeTab === ListSongRequests::ALL),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                self::answer('added', SongRequest::ADDED, 'Marcar como adicionado', Heroicon::OutlinedCheck)->color('success'),
                self::answer('refused', SongRequest::REFUSED, 'Recusar', Heroicon::OutlinedXMark)->color('gray'),
                self::answer('restore', SongRequest::NEW, 'Voltar para novos', Heroicon::OutlinedArrowUturnLeft)->color('gray'),
                DeleteAction::make()->iconButton()->tooltip('Excluir'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::answerAll('added', SongRequest::ADDED, 'Marcar como adicionados', Heroicon::OutlinedCheck),
                    self::answerAll('refused', SongRequest::REFUSED, 'Recusar', Heroicon::OutlinedXMark),
                    self::answerAll('restore', SongRequest::NEW, 'Voltar para novos', Heroicon::OutlinedArrowUturnLeft),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(fn (ListSongRequests $livewire): string => $livewire->activeTab === SongRequest::NEW ? 'Nenhum pedido novo' : 'Nenhum pedido');
    }

    public static function getPages(): array
    {
        return ['index' => ListSongRequests::route('/')];
    }

    /** A new request can be added or refused; an answered one can only go back. */
    private static function answer(string $name, string $status, string $label, Heroicon $icon): Action
    {
        return Action::make($name)->label($label)->icon($icon)->iconButton()->tooltip($label)
            ->visible(fn (SongRequest $record): bool => ($status === SongRequest::NEW) !== ($record->status === SongRequest::NEW))
            ->action(fn (SongRequest $record) => $record->update(['status' => $status]));
    }

    private static function answerAll(string $name, string $status, string $label, Heroicon $icon): BulkAction
    {
        return BulkAction::make($name)->label($label)->icon($icon)
            ->action(fn (Collection $records) => $records->toQuery()->update(['status' => $status]))
            ->deselectRecordsAfterCompletion();
    }
}
