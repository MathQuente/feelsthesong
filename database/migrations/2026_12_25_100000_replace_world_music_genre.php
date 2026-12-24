<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\AiredDay;
use App\Support\GenreResolver;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Artists whose genre nobody could tell: their songs leave the game. */
    private const DROPPED = [
        'Chani Nattan & BK', 'Chani Nattan, Inderpal Moga & Mad Mix', 'Diljit Dosanjh, Chani Nattan & Tru-Skool',
        'Sukha, Jassa Dhillon & Chani Nattan', 'Sidi Touré', 'BélO', 'Carioca', 'Otis',
    ];

    public function up(): void
    {
        foreach (GenreResolver::WORLD_ARTISTS as $artist => $genre) {
            Song::where('artist', $artist)->whereIn('genre', GenreResolver::WORLD)->update(['genre' => $genre]);
        }

        $dropped = Song::where('category', DailyChallenge::GENERAL)
            ->whereIn('artist', self::DROPPED)
            ->whereIn('genre', GenreResolver::WORLD)
            ->get();

        // One by one: deactivating is what moves the days still to come to other songs.
        $dropped->each(fn (Song $song) => $song->update(['active' => false]));

        // The days over keep their date and get another song.
        AiredDay::withdraw($dropped);
    }

    public function down(): void
    {
        // Which song each day had is not kept.
    }
};
