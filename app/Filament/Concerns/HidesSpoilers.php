<?php

namespace App\Filament\Concerns;

use App\Models\DailyChallenge;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

trait HidesSpoilers
{
    /** Hides the song of every day, so the admin does not spoil the game for herself. On until turned off. */
    public bool $antiSpoiler = true;

    /** @var list<int> days shown anyway while the anti-spoiler is on; forgotten on reload */
    public array $revealed = [];

    public function mountHidesSpoilers(): void
    {
        $this->antiSpoiler = (bool) session('admin.anti_spoiler', true);
    }

    public function isGuarding(): bool
    {
        return $this->antiSpoiler;
    }

    public function isRevealed(DailyChallenge $day): bool
    {
        return in_array($day->id, $this->revealed, true);
    }

    public function spoils(DailyChallenge $day): bool
    {
        return $this->antiSpoiler && ! $this->isRevealed($day);
    }

    public function toggleRevealed(DailyChallenge $day): void
    {
        $this->revealed = $this->isRevealed($day)
            ? array_values(array_diff($this->revealed, [$day->id]))
            : [...$this->revealed, $day->id];
    }

    protected function antiSpoilerAction(): Action
    {
        return Action::make('antiSpoiler')
            ->label(fn (): string => $this->antiSpoiler ? 'Anti-spoiler: ligado' : 'Anti-spoiler: desligado')
            ->icon(fn (): Heroicon => $this->antiSpoiler ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
            ->color(fn (): string => $this->antiSpoiler ? 'success' : 'gray')
            ->action(function () {
                $this->antiSpoiler = ! $this->antiSpoiler;
                session()->put('admin.anti_spoiler', $this->antiSpoiler);
            });
    }
}
