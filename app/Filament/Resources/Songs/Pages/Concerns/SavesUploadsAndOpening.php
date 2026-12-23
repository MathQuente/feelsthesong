<?php

namespace App\Filament\Resources\Songs\Pages\Concerns;

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\AudioClip;
use App\Support\OpeningTag;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * The form fields that are not columns: the uploaded files and the three parts of the opening text.
 *
 * @property Song|null $record
 */
trait SavesUploadsAndOpening
{
    /** How many times files were saved on this page. The file fields are keyed by it, see SongForm. */
    public int $filesSaved = 0;

    /** @var array<string, string> what goes to song_media once the song exists */
    private array $media = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function takeExtraFields(array $data): array
    {
        if (static::getResource()::category() === DailyChallenge::ANIMES) {
            $data['details'] = [...($this->record->details ?? []), ...($data['details'] ?? [])];
            $tag = OpeningTag::join($data['opening_type'] ?? null, $data['opening_number'] ?? null, $data['opening_note'] ?? null);

            if ($tag !== null || array_key_exists('opening', $data['details'])) {
                $data['details']['opening'] = $tag;
            }

            // Both are optional for an anime, and the columns take no null.
            $data['title'] = ($data['title'] ?? null) ?: $data['work'];
            $data['artist'] ??= '';
        }

        $audio = $data['audio_file'] ?? null;
        $cover = $data['cover_file'] ?? null;

        if ($audio instanceof TemporaryUploadedFile) {
            $clip = $this->converted('audio_file', fn () => AudioClip::cut($audio->getRealPath(), (int) ($data['audio_start'] ?? 0)));
            $this->media += ['audio_token' => $token = Str::random(40), 'audio' => base64_encode($clip['audio'])];
            $data['preview_url'] = Song::AUDIO_PATH.$token;
            $data['length'] = $clip['seconds'];
        }

        if ($cover instanceof TemporaryUploadedFile) {
            $jpeg = $this->converted('cover_file', fn () => AudioClip::cover($cover->getRealPath()));
            $this->media += ['cover_token' => $token = Str::random(40), 'cover' => base64_encode($jpeg)];
            $data['artwork_url'] = Song::COVER_PATH.$token;
        } elseif ($audio instanceof TemporaryUploadedFile && blank($data['artwork_url'] ?? null)) {
            $data['artwork_url'] = Song::DEFAULT_COVER;
        }

        // Kept until here, so a refused start second does not ask for the file again.
        foreach ([$audio, $cover] as $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
        }

        unset($data['audio_file'], $data['cover_file'], $data['audio_start'], $data['opening_type'], $data['opening_number'], $data['opening_note']);

        return $data;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $convert
     * @return T
     */
    private function converted(string $field, \Closure $convert): mixed
    {
        try {
            return $convert();
        } catch (RuntimeException $problem) {
            throw ValidationException::withMessages(["data.{$field}" => $problem->getMessage()]);
        }
    }

    /** @return bool whether there was a new file */
    private function saveMedia(): bool
    {
        if ($this->media !== []) {
            $this->record->media()->updateOrCreate([], $this->media);
            $this->media = [];
            $this->filesSaved++;

            return true;
        }

        return false;
    }
}
