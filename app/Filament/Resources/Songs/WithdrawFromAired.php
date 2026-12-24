<?php

namespace App\Filament\Resources\Songs;

use App\Models\Song;
use App\Support\AiredDay;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

/** The choice, made while deactivating, of also taking the songs off the days on air. */
class WithdrawFromAired
{
    public const FIELD = 'withdraw_aired';

    /** @param  array<int, int|string>  $songIds */
    public static function days(array $songIds): int
    {
        return AiredDay::daysOf($songIds)->count();
    }

    public static function toggle(): Toggle
    {
        return Toggle::make(self::FIELD)
            ->label('Tirar também dos dias que já saíram');
    }

    /** @param  array<int, int|string>  $songIds */
    public static function warning(array $songIds): string
    {
        $days = self::days($songIds);
        $what = $days === 1 ? '1 dia no ar recebe' : "{$days} dias no ar recebem";
        $today = AiredDay::daysOf($songIds)->whereDate('date', today())->exists() ? ', contando o de hoje' : '';

        return "{$what} outra música{$today}: uma ainda sem dia ou, se faltar, uma do fim da agenda, que fica mais curta. Quem já jogou vai ver como não jogado, e reativar não desfaz.";
    }

    /** @param  Collection<int, Song>  $songs */
    public static function run(Collection $songs): void
    {
        ['replaced' => $replaced, 'kept' => $kept] = AiredDay::withdraw($songs);

        $notification = Notification::make()
            ->title($replaced === 1 ? '1 dia trocado.' : "{$replaced} dias trocados.");

        if ($kept > 0) {
            $notification->warning()->body($kept === 1
                ? '1 dia ficou como estava: não há música para colocar no lugar.'
                : "{$kept} dias ficaram como estavam: não há música para colocar no lugar.");
        } else {
            $notification->success();
        }

        $notification->send();
    }
}
