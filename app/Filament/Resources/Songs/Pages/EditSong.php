<?php

namespace App\Filament\Resources\Songs\Pages;

use App\Filament\Resources\Songs\Pages\Concerns\PicksFromItunes;
use App\Filament\Resources\Songs\Pages\Concerns\SavesUploadsAndOpening;
use App\Filament\Resources\Songs\Pages\Concerns\WarnsWhenOutOfTheGame;
use App\Filament\Resources\Songs\SongResource;
use App\Support\OpeningTag;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

abstract class EditSong extends EditRecord
{
    use PicksFromItunes;
    use SavesUploadsAndOpening;
    use WarnsWhenOutOfTheGame;

    /** @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, ...OpeningTag::split($data['details']['opening'] ?? null), 'audio_start' => 0];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->takeExtraFields($data);
    }

    protected function afterSave(): void
    {
        // The form still points at the sent file and the old addresses: a second save would undo this one.
        if ($this->saveMedia()) {
            $this->fillForm();
        }
        $this->warnWhenOutOfTheGame();
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->before(fn (DeleteAction $action) => SongResource::cancelDeleteWhenScheduled($action, $this->record)),
        ];
    }
}
