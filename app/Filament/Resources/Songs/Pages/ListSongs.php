<?php

namespace App\Filament\Resources\Songs\Pages;

use App\Filament\Concerns\RemembersTablePage;
use App\Models\DailyChallenge;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

abstract class ListSongs extends ListRecords
{
    use RemembersTablePage;

    public function getTitle(): string
    {
        return 'Músicas · '.DailyChallenge::LABELS[static::getResource()::category()];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Adicionar música')];
    }
}
