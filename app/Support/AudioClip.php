<?php

namespace App\Support;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Turns what the admin uploads into what players get: a short clip and a small cover, tags removed. */
class AudioClip
{
    public const LENGTH = 30;

    /** The longest snippet of a round is nine seconds. */
    private const MINIMUM = 10;

    /** Only local files of these formats: a playlist or a link would make ffmpeg read elsewhere. */
    private const AUDIO = ['-protocol_whitelist', 'file', '-format_whitelist', 'mp3,mov,ogg'];

    private const PICTURE = ['-protocol_whitelist', 'file', '-format_whitelist', 'image2,png_pipe,jpeg_pipe,webp_pipe',
        // A small file can unpack into an enormous picture, more than the server's memory.
        '-max_pixels', '25000000'];

    private const SILENT_OUTPUT = ['-map_metadata', '-1', '-map_chapters', '-1', '-fflags', '+bitexact'];

    /**
     * @return array{audio: string, seconds: int} the MP3 and the length of the whole file
     *
     * @throws RuntimeException with a message for the admin
     */
    public static function cut(string $path, int $start): array
    {
        $seconds = self::seconds($path);

        if ($start < 0 || $seconds - $start < self::MINIMUM) {
            throw new RuntimeException('Sobram menos de '.self::MINIMUM.' segundos a partir desse ponto. O arquivo tem '.(int) $seconds.' s.');
        }

        // Padded with silence up to the length the player expects.
        $audio = self::convert([...self::AUDIO, '-ss', (string) $start, '-i', $path], [
            '-map', '0:a:0', '-vn', '-sn', '-dn', '-af', 'apad', '-t', (string) self::LENGTH,
            '-ac', '2', '-ar', '44100', '-b:a', '128k', '-id3v2_version', '0', '-write_id3v1', '0', '-f', 'mp3',
        ]);

        return ['audio' => $audio, 'seconds' => (int) round($seconds)];
    }

    /**
     * What the file says about its song, to fill the form with. Nothing of it reaches the clip.
     *
     * @return array<string, string> only what was found, keyed like the columns of a song
     */
    public static function tags(string $path): array
    {
        $found = self::run(['ffprobe', '-v', 'error', ...self::AUDIO, '-show_entries', 'format_tags:stream_tags', '-of', 'json', $path]);
        // Old files carry tags in other encodings.
        $info = json_decode($found->output(), true, flags: JSON_INVALID_UTF8_SUBSTITUTE);

        // OGG keeps them on the stream, in capitals or not; the others on the file.
        $tags = array_change_key_case([...($info['streams'][0]['tags'] ?? []), ...($info['format']['tags'] ?? [])]);
        $filled = array_filter(array_map(fn (mixed $value): string => mb_substr(trim((string) $value), 0, 255), $tags), filled(...));
        $date = preg_match('/^(\d{4})(?:-(\d{2})-(\d{2}))?/', $filled['date'] ?? '', $parts)
            ? $parts[1].'-'.($parts[2] ?? '01').'-'.($parts[3] ?? '01')
            : null;

        return array_filter([
            'title' => $filled['title'] ?? null,
            'artist' => $filled['artist'] ?? null,
            'album' => $filled['album'] ?? null,
            'release_date' => $date,
        ]);
    }

    /** A 300px square JPEG of the middle of the picture. */
    public static function cover(string $path): string
    {
        return self::convert([...self::PICTURE, '-i', $path], [
            '-vf', 'scale=300:300:force_original_aspect_ratio=increase,crop=300:300',
            '-frames:v', '1', '-c:v', 'mjpeg', '-f', 'image2pipe',
        ]);
    }

    private static function seconds(string $path): float
    {
        $found = self::run([
            'ffprobe', '-v', 'error', ...self::AUDIO, '-select_streams', 'a:0',
            '-show_entries', 'stream=codec_type:format=duration', '-of', 'json', $path,
        ]);
        $info = json_decode($found->output(), true);

        if ($found->failed() || empty($info['streams'])) {
            throw new RuntimeException('Esse arquivo não é um áudio que eu consiga ler. Envie MP3, M4A ou OGG.');
        }

        return (float) ($info['format']['duration'] ?? 0);
    }

    /**
     * @param  list<string>  $input
     * @param  list<string>  $output
     */
    private static function convert(array $input, array $output): string
    {
        $target = (string) tempnam(sys_get_temp_dir(), 'clip');

        try {
            $done = self::run(['ffmpeg', '-v', 'error', '-nostdin', '-y', ...$input, ...self::SILENT_OUTPUT, ...$output, $target]);

            if ($done->failed() || filesize($target) === 0) {
                throw new RuntimeException('Não consegui converter esse arquivo.');
            }

            return (string) file_get_contents($target);
        } finally {
            @unlink($target);
        }
    }

    /** @param  list<string>  $command */
    private static function run(array $command): ProcessResult
    {
        // The free instance has a tenth of a CPU.
        try {
            return Process::timeout(120)->run($command);
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('A conversão demorou demais. Tente um arquivo menor.');
        }
    }
}
