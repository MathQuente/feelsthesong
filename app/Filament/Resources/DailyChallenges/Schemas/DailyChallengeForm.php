<?php

namespace App\Filament\Resources\DailyChallenges\Schemas;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\AiredDay;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class DailyChallengeForm
{
    public static function configure(Schema $schema, string $category): Schema
    {
        return $schema->components([
            DatePicker::make('date')
                ->label('Dia')
                ->required()
                ->live()
                // Only a new day may go into the past: moving one there would leave a hole ahead.
                // The floor only catches a mistyped year, which would renumber everything.
                ->minDate(fn (?DailyChallenge $record) => $record && ! $record->isReleased() ? today()->addDay() : '2000-01-01')
                ->disabled(fn (?DailyChallenge $record): bool => (bool) $record?->isReleased())
                ->helperText(fn (Get $get, ?DailyChallenge $record): ?string => ! $record && self::isPast($get('date'))
                    ? 'Os números dos desafios seguintes mudam, e links já compartilhados passam a abrir outro dia.'
                    : null)
                ->rules([
                    // By day, not by the stored text: the column may carry a time.
                    fn (?DailyChallenge $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($category, $record) {
                        $taken = DailyChallenge::where('category', $category)->whereDate('date', $value)
                            ->when($record, fn ($days) => $days->whereKeyNot($record->getKey()))
                            ->exists();

                        if ($taken) {
                            $fail('Este modo já tem um desafio nesse dia.');
                        }
                    },
                ]),
            Select::make('song_id')
                ->label('Música')
                ->required()
                ->searchable()
                ->getSearchResultsUsing(fn (string $search, Get $get, ?DailyChallenge $record): array => self::search($category, $search, AiredDay::covers($get('date')), $record))
                ->getOptionLabelUsing(fn ($value): ?string => ($song = Song::whereKey($value)->first()) ? self::label($song) : null)
                ->rules([
                    fn (Get $get, ?DailyChallenge $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($category, $get, $record) {
                        $aired = AiredDay::covers($get('date'));

                        // Saving an aired day with its own song changes nothing, whatever became of it.
                        if ($aired && $record?->isReleased() && $record->song_id === (int) $value) {
                            return;
                        }

                        if (! Song::playable($category)->whereKey($value)->exists()) {
                            $fail('Esta música é de outro modo ou está fora do jogo (faltam dados).');

                            return;
                        }

                        // Ahead, one day each; on air, a song still to come may move there.
                        $taken = DailyChallenge::where('song_id', $value)
                            ->when($record, fn ($days) => $days->whereKeyNot($record->getKey()))
                            ->when($aired, fn ($days) => $days->released(), fn ($days) => $days->whereDate('date', '>=', today()))
                            ->exists();

                        if ($taken) {
                            $fail($aired ? 'Esta música já saiu em outro dia.' : 'Esta música já tem um dia marcado.');
                        }
                    },
                ])
                ->helperText(fn (Get $get, ?DailyChallenge $record): string => match (true) {
                    (bool) $record?->isReleased() => 'Quem já jogou este dia vai vê-lo como não jogado. A música que sai volta para a fila; se ela tem problema, desative-a antes.',
                    AiredDay::covers($get('date')) => 'Músicas completas deste modo que ainda não saíram. Uma agendada é movida para este dia.',
                    default => 'Só músicas completas deste modo, que ainda não têm dia.',
                }),
        ])->columns(1);
    }

    private static function isPast(mixed $date): bool
    {
        return filled($date) && Carbon::parse($date)->startOfDay()->lt(today());
    }

    /**
     * Songs of the mode matching the title, work or artist: for a day ahead, the ones with no
     * day; for one on air, the ones that never aired elsewhere.
     *
     * @return array<int, string>
     */
    public static function search(string $category, string $term, bool $aired = false, ?DailyChallenge $record = null): array
    {
        $songs = Song::playable($category)->matching(['title', 'work', 'artist'], $term)
            ->whereDoesntHave('dailyChallenges', fn ($days) => $days
                ->when($aired, fn ($days) => $days->released())
                ->when($record, fn ($days) => $days->whereKeyNot($record->getKey())));

        if ($aired) {
            // Marked without the date, which would tell when the answer comes.
            $songs->withExists(['dailyChallenges as scheduled' => fn ($days) => $days->upcoming()]);
        }

        return $songs->limit(50)->get()
            ->mapWithKeys(fn (Song $song) => [$song->id => self::label($song).($song->getAttribute('scheduled') ? ' (agendada)' : '')])
            ->all();
    }

    public static function label(Song $song): string
    {
        return ($song->work ? "{$song->work}: " : '').$song->title.($song->artist === '' ? '' : " — {$song->artist}");
    }
}
