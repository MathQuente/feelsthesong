<?php

namespace App\Filament\Resources\SongRequests;

use App\Filament\Concerns\RemembersTablePage;
use App\Models\SongRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSongRequests extends ListRecords
{
    use RemembersTablePage;

    public const ALL = 'all';

    protected static string $resource = SongRequestResource::class;

    public function getTabs(): array
    {
        $only = fn (string $status) => fn (Builder $query) => $query->where('status', $status);

        return [
            SongRequest::NEW => Tab::make('Novos')->modifyQueryUsing($only(SongRequest::NEW)),
            SongRequest::ADDED => Tab::make('Adicionados')->modifyQueryUsing($only(SongRequest::ADDED)),
            SongRequest::REFUSED => Tab::make('Recusados')->modifyQueryUsing($only(SongRequest::REFUSED)),
            self::ALL => Tab::make('Todos'),
        ];
    }
}
