<?php

use App\Models\DailyChallenge;
use App\Models\Song;
use App\Support\GenreResolver;
use App\Support\ItunesLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function worldSong(string $artist, string $genre = 'Worldwide', array $attributes = []): Song
{
    return Song::create([
        'itunes_id' => fake()->unique()->numberBetween(1, 1_000_000),
        'title' => fake()->unique()->word(), 'artist' => $artist, 'album' => 'Disco', 'genre' => $genre,
        'length' => 200, 'release_date' => '2000-01-01',
        'preview_url' => 'https://example.com/preview.m4a', 'artwork_url' => 'https://example.com/cover.jpg',
        ...$attributes,
    ]);
}

function worldDay(Song $song, int $days): DailyChallenge
{
    return DailyChallenge::create(['song_id' => $song->id, 'date' => today()->addDays($days)]);
}

function runWorldMigration(): void
{
    (require database_path('migrations/2026_12_25_100000_replace_world_music_genre.php'))->up();
}

it('gives the listed artists their own genre instead of world music', function () {
    $listed = worldSong('Legião Urbana');
    $translated = worldSong('Clara Nunes', 'Música do mundo');
    $already = worldSong('Titãs', 'Pop');
    $unknown = worldSong('Alguém');

    runWorldMigration();

    expect([$listed->fresh()->genre, $translated->fresh()->genre, $already->fresh()->genre, $unknown->fresh()->genre])
        ->toBe(['Rock', 'Samba', 'Pop', 'Worldwide'])
        ->and($unknown->fresh()->active)->toBeTrue();
});

it('takes the others out of the game and out of every day, aired ones too', function () {
    $out = worldSong('Sidi Touré');
    $rock = worldSong('Otis', 'Rock');
    $anime = worldSong('Carioca', 'Worldwide', ['category' => 'animes', 'work' => 'A']);
    $waiting = [worldSong('Banda A', 'Rock'), worldSong('Banda B', 'Rock')];
    $aired = worldDay($out, -3);
    $coming = worldDay($out, 2);

    runWorldMigration();

    expect($out->fresh()->active)->toBeFalse()
        ->and($rock->fresh()->active)->toBeTrue()
        ->and($anime->fresh()->active)->toBeTrue()
        ->and(DailyChallenge::where('song_id', $out->id)->count())->toBe(0)
        ->and(DailyChallenge::whereDate('date', $aired->date)->exists())->toBeTrue()
        ->and(DailyChallenge::whereDate('date', $coming->date)->exists())->toBeTrue();
});

it('names the genre of new songs of those artists', function () {
    expect(GenreResolver::resolve('Worldwide', 'Os Paralamas do Sucesso'))->toBe('Rock')
        ->and(GenreResolver::resolve('Worldwide', 'Alguém'))->toBe('Worldwide')
        ->and(GenreResolver::resolve('Forró', 'Legião Urbana'))->toBe('Forró')
        ->and(ItunesLookup::attributes(['trackId' => 1, 'artistName' => 'Michel Teló', 'primaryGenreName' => 'Worldwide'])['genre'])->toBe('Sertanejo');
});
