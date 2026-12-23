<?php

namespace App\Filament\Resources\Songs\Pages\Concerns;

use App\Models\Song;
use Filament\Notifications\Notification;

/** @property Song $record */
trait WarnsWhenOutOfTheGame
{
    protected function warnWhenOutOfTheGame(): void
    {
        // A song taken out on purpose needs no warning.
        if ($this->record->active && ! $this->record->isPlayable()) {
            Notification::make()->warning()
                ->title('Salvo, mas fora do jogo')
                ->body('Faltam dados (capa ou duração; no modo Geral, também álbum, data e gênero), então esta música não entra na agenda nem na busca.'
                    .($this->record->dailyChallenges()->upcoming()->exists() ? ' Ela ainda tem um dia marcado: troque a música desse dia na Agenda.' : ''))
                ->persistent()
                ->send();
        }
    }
}
