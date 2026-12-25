<?php

namespace App\Filament\Resources\DailyResults;

use App\Filament\Concerns\GuardsSpoilers;
use App\Filament\Concerns\HidesSpoilers;
use App\Filament\Concerns\RemembersTablePage;
use App\Models\DailyChallenge;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

abstract class ListDailyResults extends ListRecords implements GuardsSpoilers
{
    use HidesSpoilers;
    use RemembersTablePage;

    public function getTitle(): string
    {
        return 'Resultados · '.DailyChallenge::LABELS[static::getResource()::category()];
    }

    public function getSubheading(): string
    {
        return 'Partidas terminadas do desafio do dia. Conta partidas, não pessoas.';
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todos'),
            'on_day' => Tab::make('No dia'),
            'later' => Tab::make('Depois'),
        ];
    }

    /** Which rounds the open tab counts: null is all of them. */
    public function onDay(): ?bool
    {
        return match ($this->activeTab) {
            'on_day' => true,
            'later' => false,
            default => null,
        };
    }

    protected function getHeaderActions(): array
    {
        return [$this->antiSpoilerAction()];
    }
}
