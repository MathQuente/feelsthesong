<?php

namespace App\Filament\Resources\Songs\Pages;

use App\Filament\Resources\Songs\Pages\Concerns\PicksFromItunes;
use App\Filament\Resources\Songs\Pages\Concerns\WarnsWhenOutOfTheGame;
use App\Filament\Resources\Songs\SongResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

abstract class EditSong extends EditRecord
{
    use PicksFromItunes;
    use WarnsWhenOutOfTheGame;

    protected function afterSave(): void
    {
        $this->warnWhenOutOfTheGame();
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->before(fn (DeleteAction $action) => SongResource::cancelDeleteWhenScheduled($action, $this->record)),
        ];
    }
}
