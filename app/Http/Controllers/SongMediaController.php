<?php

namespace App\Http\Controllers;

use App\Models\SongMedia;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Uploaded clips and covers. Served from a file, which answers the ranges Safari asks for. */
class SongMediaController extends Controller
{
    public function audio(string $token): BinaryFileResponse
    {
        return $this->serve('audio', $token, 'audio/mpeg');
    }

    public function cover(string $token): BinaryFileResponse
    {
        return $this->serve('cover', $token, 'image/jpeg');
    }

    private function serve(string $column, string $token, string $type): BinaryFileResponse
    {
        // Asked even when the file is on disk: a song taken down stops being served. Browsers keep it an hour.
        $media = SongMedia::where("{$column}_token", $token);
        abort_unless($media->exists(), 404);

        $path = storage_path("framework/cache/media/{$token}");

        if (! is_file($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::replace($path, (string) base64_decode((string) $media->value($column)));
        }

        return response()->file($path, ['Content-Type' => $type])
            // Not for shared caches, which would keep serving a song already taken down.
            ->setPrivate()
            ->setMaxAge(3600);
    }
}
