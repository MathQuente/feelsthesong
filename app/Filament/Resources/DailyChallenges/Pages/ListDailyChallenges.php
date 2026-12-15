<?php

namespace App\Filament\Resources\DailyChallenges\Pages;

use App\Models\DailyChallenge;
use App\Support\ScheduleGenerator;
use App\Support\ScheduleShuffler;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

abstract class ListDailyChallenges extends ListRecords
{
    public function getTitle(): string
    {
        return 'Agenda · '.DailyChallenge::LABELS[$this->category()];
    }

    private function category(): string
    {
        return static::getResource()::category();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('shuffle')
                ->label('Embaralhar')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->requiresConfirmation()
                ->modalDescription('Muda a ordem das músicas ativas nos dias que ainda vão chegar, mantendo as datas e afastando as franquias. O que já foi ao ar não muda.')
                ->modalSubmitActionLabel('Embaralhar')
                ->action(function () {
                    $count = ScheduleShuffler::shuffle($this->category());

                    Notification::make()->success()
                        ->title($count === 0 ? 'Não há o que embaralhar: precisa de pelo menos 2 dias futuros.' : "{$count} dias reordenados.")
                        ->send();
                }),
            Action::make('generate')
                ->label('Gerar agenda')
                ->icon(Heroicon::OutlinedSparkles)
                ->modalSubmitActionLabel('Gerar')
                ->modalDescription('Dá um dia a cada música ativa que ainda não tem, sorteando e afastando as franquias.')
                ->schema([
                    DatePicker::make('start')->label('Começar em')->minDate(today()->addDay())->helperText('Vazio: logo depois do último dia.'),
                ])
                ->action(function (array $data) {
                    try {
                        $result = ScheduleGenerator::generate($this->category(), filled($data['start'] ?? null) ? Carbon::parse($data['start']) : null);
                    } catch (InvalidArgumentException) {
                        Notification::make()->danger()->title('Já existem dias nessa data ou depois.')->body('Escolha uma data de início mais tarde.')->send();

                        return;
                    }

                    Notification::make()->success()
                        ->title($result['count'] === 0 ? 'Todas as músicas já têm dia.' : "{$result['count']} ".($result['count'] === 1 ? 'dia criado' : 'dias criados')." a partir de {$result['start']->format('d/m/Y')}.")
                        ->send();
                }),
            CreateAction::make()
                ->label('Criar dia')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'category' => $this->category()]),
        ];
    }
}
