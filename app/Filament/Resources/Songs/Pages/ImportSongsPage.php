<?php

namespace App\Filament\Resources\Songs\Pages;

use App\Filament\Resources\Songs\Schemas\SongForm;
use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\ArtistLines;
use App\Support\BatchImport;
use App\Support\OpeningTag;
use App\Support\VersionPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;

/**
 * Many songs at once. The rows looked up live in the cache, one batch per person and mode,
 * so a reload does not lose them; the browser only holds what the person chooses.
 *
 * @phpstan-import-type Row from BatchImport
 *
 * @phpstan-type Groups array{ready: array<int, Row>, check: array<int, Row>, repeated: array<int, Row>, missing: array<int, Row>, pending: array<int, Row>}
 *
 * @property-read Schema $form
 * @property-read Groups $groups
 */
class ImportSongsPage extends Page
{
    protected string $view = 'filament.import-songs';

    private const HOURS_KEPT = 6;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, bool> */
    public array $ticked = [];

    /** @var array<int, int|string> */
    public array $picked = [];

    /** @var array<int, array{type?: string|null, number?: int|string|null}> */
    public array $openings = [];

    public string $missingLines = '';

    /** @var array{saved: int, playable: int}|null */
    public ?array $summary = null;

    public function mount(): void
    {
        abort_unless(static::getResource()::canCreate(), 403);

        $batch = $this->batch();
        $this->form->fill(['per_artist' => ArtistLines::PER_ARTIST[0], ...$batch['work'] ?? []]);
        $this->ticked = $batch['ticked'] ?? [];
        $this->picked = $batch['picked'] ?? [];
        $this->openings = $batch['openings'] ?? [];
        $this->refreshRows();
    }

    public function getTitle(): string
    {
        return 'Importar em lote · '.DailyChallenge::LABELS[$this->category()];
    }

    public function getBreadcrumb(): string
    {
        return 'Importar em lote';
    }

    public function category(): string
    {
        return static::getResource()::category();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            ...($this->category() === DailyChallenge::GENERAL ? [] : SongForm::workSections($this->category(), withOpening: false)),
            Textarea::make('lines')
                ->label('Músicas, uma por linha')
                ->placeholder($this->takesArtists() ? 'Artista - Música, ou só o artista' : 'Artista - Música')
                ->helperText('Até '.BatchImport::MAX.' linhas.'.($this->takesArtists() ? ' Uma linha só com o artista traz as mais tocadas dele que faltam no catálogo.' : '').' Cada música leva de 3 a 9 segundos. Deixe a aba aberta.')
                ->rows(10)
                ->visible(fn (): bool => $this->rows() === []),
            Select::make('per_artist')
                ->label('Quantas por artista')
                ->options(array_combine(ArtistLines::PER_ARTIST, array_map(strval(...), ArtistLines::PER_ARTIST)))
                ->default(ArtistLines::PER_ARTIST[0])
                ->selectablePlaceholder(false)
                ->visible(fn (): bool => $this->takesArtists() && $this->rows() === []),
        ]);
    }

    /** What the person chooses is kept with the rows, for a reload. */
    public function updated(string $property): void
    {
        if (preg_match('/^(ticked|picked|openings)\b/', $property)) {
            $this->store($this->rows());
        }
    }

    /** @return bool whether the search can start */
    public function start(): bool
    {
        $data = $this->form->getState();
        $rows = $this->read((string) ($data['lines'] ?? ''));

        if ($rows === null) {
            return false;
        }

        $this->summary = null;
        $this->store($rows);
        $this->refreshRows();

        return true;
    }

    /** One step of the search; the page calls it again while it answers "more". */
    public function step(): string
    {
        $rows = $this->rows();
        $result = BatchImport::step($rows, $this->category(), explicit: true);
        $this->store($rows);
        $this->refreshRows();

        return $result;
    }

    /** Searches again the lines that found nothing, adding to the list. */
    public function searchMissing(): bool
    {
        $kept = array_filter($this->rows(), fn (array $row) => ! in_array($row['state'], ['missing', 'invalid', 'failed'], true));
        $new = $this->read($this->missingLines, array_values($kept));

        if ($new === null) {
            return false;
        }

        // The rows kept stay first, so what was chosen for them still points at them.
        $this->reindex(array_keys($kept));
        $this->store([...array_values($kept), ...$new]);
        $this->refreshRows();

        return true;
    }

    public function toggleAll(): void
    {
        $ready = array_keys($this->groups['ready']);
        $on = array_filter($ready, fn (int $index) => $this->ticked[$index] ?? false) === [];

        foreach ($ready as $index) {
            $this->ticked[$index] = $on;
        }

        $this->store($this->rows());
    }

    public function add(): void
    {
        $rows = $this->rows();
        $category = $this->category();
        $work = $category === DailyChallenge::GENERAL ? [] : $this->work();
        $openings = [];

        foreach ($this->openings as $index => $opening) {
            $type = $opening['type'] ?? null;
            $number = filter_var($opening['number'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);

            if (is_string($type) && isset(OpeningTag::TYPES[$type])) {
                $openings[$index] = OpeningTag::join($type, $number ?: null, null);
            }
        }

        $saved = BatchImport::save($rows, $this->picks(), $this->chosen(), $category, $work, $openings);

        if ($saved === []) {
            Notification::make()->warning()->title('Nada para adicionar.')->send();

            return;
        }

        $this->summary = ['saved' => count($saved), 'playable' => Song::playable($category)->whereKey($saved)->count()];
        $this->discard();
    }

    public function discard(): void
    {
        Cache::forget($this->cacheKey());
        $this->reset('ticked', 'picked', 'openings', 'missingLines');
        unset($this->rows);
        unset($this->groups);
        $this->form->fill();
    }

    /** @return list<Row> */
    #[Computed]
    public function rows(): array
    {
        return $this->batch()['rows'] ?? [];
    }

    /**
     * The ticked rows that will really be saved, for the button and the save.
     *
     * @return list<int>
     */
    public function chosen(): array
    {
        $groups = $this->groups;

        return array_values(array_filter(
            array_keys($groups['ready'] + $groups['check']),
            fn (int $index) => $this->ticked[$index] ?? false,
        ));
    }

    /**
     * The rows by what happens to each, keyed by their position in the batch.
     *
     * @return Groups
     */
    #[Computed]
    public function groups(): array
    {
        $rows = $this->rows();
        $repeated = BatchImport::repeated($rows, $this->picks(), $this->category(), $this->data['work'] ?? null);
        $groups = ['ready' => [], 'check' => [], 'repeated' => [], 'missing' => [], 'pending' => []];

        foreach ($rows as $index => $row) {
            $group = match (true) {
                isset($repeated[$index]) => 'repeated',
                $row['state'] === 'ready' => 'ready',
                $row['state'] === 'check' => 'check',
                $row['state'] === 'pending' => 'pending',
                default => 'missing',
            };

            $groups[$group][$index] = $row;
        }

        return $groups;
    }

    /**
     * Why a version deserves a second listen. Only general music: every game track is a soundtrack.
     *
     * @param  array<string, mixed>  $version
     * @return list<string>
     */
    public function warnings(array $version): array
    {
        if ($this->category() !== DailyChallenge::GENERAL) {
            return [];
        }

        return array_values(array_filter([
            VersionPicker::isCompilation($version['album']) ? 'coletânea ou trilha' : null,
            VersionPicker::mayHaveCrowd($version['title'].' '.$version['album']) ? 'acústico que pode ter plateia' : null,
        ]));
    }

    /** @return array<int, int> the chosen version of each row, as far as it exists */
    private function picks(): array
    {
        return array_map('intval', $this->picked);
    }

    /** @return array<string, mixed> the columns every song of the batch gets */
    private function work(): array
    {
        $data = $this->form->getState();
        $columns = array_intersect_key($data, array_flip(['work', 'franchise', 'work_aliases', 'work_year', 'work_genre', 'details']));
        $columns['details'] = array_filter($columns['details'] ?? [], filled(...));

        return $columns;
    }

    private function takesArtists(): bool
    {
        return $this->category() === DailyChallenge::GENERAL;
    }

    private function refuseTooMany(int $total, int $artists, int $each, bool $canChooseEach): void
    {
        $notification = Notification::make()->danger();

        if ($artists === 0) {
            $notification->title("São {$total} linhas.")->body('Tire '.($total - BatchImport::MAX).' ou faça dois lotes.')->send();

            return;
        }

        $read = $artists === 1 ? '1 linha foi lida como artista' : "{$artists} linhas foram lidas como artista";

        // With rows already listed, the quantity field is not on the screen.
        $less = $canChooseEach ? 'Diminua os artistas ou a quantidade por artista.' : 'Diminua os artistas.';

        $notification->title("Pode dar {$total} músicas, e o lote leva ".BatchImport::MAX.'.')
            ->body("{$read}, com até {$each} músicas cada. {$less}")
            ->send();
    }

    /**
     * The rows of a text, artists already turned into their songs, or null when the
     * batch cannot take them.
     *
     * @param  list<Row>  $kept  rows that stay in the batch
     * @return list<Row>|null
     */
    private function read(string $text, array $kept = []): ?array
    {
        $rows = BatchImport::parse($text);
        $each = (int) ($this->data['per_artist'] ?? 0);
        $each = in_array($each, ArtistLines::PER_ARTIST, true) ? $each : ArtistLines::PER_ARTIST[0];
        $artists = $this->takesArtists() ? count(array_filter($rows, ArtistLines::is(...))) : 0;
        // Counted before asking Deezer anything, as if every artist filled their share.
        $total = count($kept) + count($rows) + $artists * ($each - 1);

        if (count($kept) + count($rows) === 0) {
            Notification::make()->danger()->title('Escreva pelo menos uma música.')->send();

            return null;
        }

        if ($total > BatchImport::MAX) {
            $this->refuseTooMany($total, $artists, $each, $kept === []);

            return null;
        }

        if ($artists === 0) {
            return $rows;
        }

        $expanded = ArtistLines::expand($rows, $each, $kept);

        if ($expanded['nothing'] !== []) {
            Notification::make()->warning()
                ->title('Nada novo de '.implode(', ', $expanded['nothing']).'.')
                ->body('O que há já está no catálogo ou é ao vivo, remix etc.')
                ->send();

            // Nothing to search: what was written stays in the field.
            if ($expanded['rows'] === []) {
                return null;
            }
        }

        return $expanded['rows'];
    }

    /** Ticks what is new and ready, and lists what found nothing to be corrected. */
    private function refreshRows(): void
    {
        unset($this->rows);
        unset($this->groups);
        $groups = $this->groups;

        foreach ($groups['ready'] as $index => $row) {
            $this->ticked[$index] ??= true;
        }

        $this->missingLines = implode("\n", array_column($groups['missing'], 'line'));
    }

    /** @param  list<int>  $before  where each row kept used to be */
    private function reindex(array $before): void
    {
        $this->ticked = $this->moved($this->ticked, $before);
        $this->picked = $this->moved($this->picked, $before);
        $this->openings = $this->moved($this->openings, $before);
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $choices
     * @param  list<int>  $before
     * @return array<int, T>
     */
    private function moved(array $choices, array $before): array
    {
        $moved = [];

        foreach ($before as $index => $old) {
            if (isset($choices[$old])) {
                $moved[$index] = $choices[$old];
            }
        }

        return $moved;
    }

    /** @return array{rows?: list<Row>, work?: array<string, mixed>, ticked?: array<int, bool>, picked?: array<int, int|string>, openings?: array<int, array{type?: string|null, number?: int|string|null}>} */
    private function batch(): array
    {
        return Cache::get($this->cacheKey(), []);
    }

    /** @param  list<Row>  $rows */
    private function store(array $rows): void
    {
        $work = array_diff_key($this->data ?? [], ['lines' => true]);

        Cache::put($this->cacheKey(), [
            'rows' => $rows,
            'work' => $work,
            'ticked' => $this->ticked,
            'picked' => $this->picked,
            'openings' => $this->openings,
        ], now()->addHours(self::HOURS_KEPT));
    }

    private function cacheKey(): string
    {
        return 'song-batch:'.auth()->id().':'.$this->category();
    }
}
