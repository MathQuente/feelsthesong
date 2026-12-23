<?php

namespace App\Filament\Resources\Songs\Pages;

use App\Filament\Resources\Songs\Pages\Concerns\PicksFromItunes;
use App\Filament\Resources\Songs\Pages\Concerns\SavesUploadsAndOpening;
use App\Filament\Resources\Songs\Pages\Concerns\WarnsWhenOutOfTheGame;
use App\Models\DailyChallenge;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

abstract class CreateSong extends CreateRecord
{
    use PicksFromItunes;
    use SavesUploadsAndOpening;
    use WarnsWhenOutOfTheGame;

    public function getTitle(): string
    {
        return 'Adicionar música · '.DailyChallenge::LABELS[static::getResource()::category()];
    }

    public function getBreadcrumb(): string
    {
        return 'Adicionar';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Adicionar');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Adicionar e continuar');
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$this->takeExtraFields($data), 'category' => static::getResource()::category()];
    }

    protected function afterCreate(): void
    {
        $this->saveMedia();
        $this->warnWhenOutOfTheGame();
    }
}
