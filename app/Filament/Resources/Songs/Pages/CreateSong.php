<?php

namespace App\Filament\Resources\Songs\Pages;

use App\Filament\Resources\Songs\Pages\Concerns\PicksFromItunes;
use App\Filament\Resources\Songs\Pages\Concerns\WarnsWhenOutOfTheGame;
use App\Models\DailyChallenge;
use Filament\Resources\Pages\CreateRecord;

abstract class CreateSong extends CreateRecord
{
    use PicksFromItunes;
    use WarnsWhenOutOfTheGame;

    public function getTitle(): string
    {
        return 'Criar música · '.DailyChallenge::LABELS[static::getResource()::category()];
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'category' => static::getResource()::category()];
    }

    protected function afterCreate(): void
    {
        $this->warnWhenOutOfTheGame();
    }
}
