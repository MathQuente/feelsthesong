<?php

namespace App\Filament\Resources\DailyChallenges\Pages;

use App\Filament\Concerns\RemembersTablePage;
use App\Models\DailyChallenge;
use App\Support\AiredDay;
use App\Support\ScheduleGenerator;
use App\Support\ScheduleShuffler;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

abstract class ListDailyChallenges extends ListRecords
{
    use RemembersTablePage;

    /** Hides the song of every day, so the admin does not spoil the game for herself. On until turned off. */
    public bool $antiSpoiler = true;

    /** @var list<int> days shown anyway while the anti-spoiler is on; forgotten on reload */
    public array $revealed = [];

    public function mount(): void
    {
        parent::mount();

        $this->antiSpoiler = (bool) session('admin.anti_spoiler', true);
    }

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
            Action::make('antiSpoiler')
                ->label(fn (): string => $this->antiSpoiler ? 'Anti-spoiler: ligado' : 'Anti-spoiler: desligado')
                ->icon(fn (): Heroicon => $this->antiSpoiler ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
                ->color(fn (): string => $this->antiSpoiler ? 'success' : 'gray')
                ->action(function () {
                    $this->antiSpoiler = ! $this->antiSpoiler;
                    session()->put('admin.anti_spoiler', $this->antiSpoiler);
                }),
            Action::make('shuffle')
                ->label('Embaralhar')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->modalDescription('Muda a ordem das músicas ativas, mantendo as datas e afastando as franquias.')
                ->modalSubmitActionLabel('Embaralhar')
                ->schema([
                    Radio::make('days')
                        ->label('Quais dias')
                        ->options([
                            'upcoming' => 'Só os que vão chegar',
                            'released' => 'Só os que já saíram',
                            'all' => 'Todos',
                        ])
                        ->descriptions([
                            'released' => 'Até ontem. O resultado de quem já jogou acompanha a música; a sequência pode quebrar.',
                            'all' => 'Inclui hoje. O resultado acompanha a música só para dias que já passaram; hoje e os próximos chegam como não jogados.',
                        ])
                        ->default('upcoming')
                        ->required(),
                ])
                ->action(function (array $data) {
                    try {
                        $count = ScheduleShuffler::shuffle($this->category(), $data['days']);
                    } catch (UniqueConstraintViolationException) {
                        Notification::make()->danger()->title('A agenda mudou enquanto os dias eram embaralhados. Tente de novo.')->send();

                        return;
                    }

                    Notification::make()->success()
                        ->title($count === 0 ? 'Não há o que embaralhar: precisa de pelo menos 2 dias.' : "{$count} dias reordenados.")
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
                ->using(function (array $data): DailyChallenge {
                    $date = Carbon::parse($data['date'])->startOfDay();

                    return AiredDay::covers($date)
                        ? AiredDay::put($this->category(), $date, (int) $data['song_id'])
                        : DailyChallenge::create([...$data, 'category' => $this->category()]);
                }),
        ];
    }
}
