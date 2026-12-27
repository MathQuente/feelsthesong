<?php

use App\Filament\Resources\Songs\Games\CreateGameSong;
use App\Filament\Resources\Songs\General\CreateGeneralSong;
use App\Filament\Resources\Songs\General\ImportGeneralSongs;
use App\Models\Song;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
});

it('warns under the release date while it looks wrong, and still saves', function () {
    $page = Livewire::test(CreateGeneralSong::class)->fillForm([
        'itunes_id' => 7, 'title' => 'Papum', 'artist' => 'Kevinho', 'album' => 'Papum - Single', 'genre' => 'Brazilian',
        'length' => 139, 'release_date' => '1993-08-06', 'preview_url' => 'https://example.com/a.m4a',
        'artwork_url' => 'https://example.com/c.jpg',
    ]);

    $page->assertSee('confira o ano');
    $page->fillForm(['release_date' => '2018-05-04'])->assertDontSee('confira o ano');
    $page->fillForm(['release_date' => '1993-08-06'])->call('create')->assertHasNoFormErrors();

    expect(Song::where('itunes_id', 7)->value('release_date')->year)->toBe(1993);
});

it('has no year to doubt in a game', function () {
    Livewire::test(CreateGameSong::class)
        ->fillForm(['album' => 'Papum - Single', 'release_date' => '1993-08-06'])
        ->assertDontSee('confira o ano');
});

it('warns about the version chosen in a batch', function () {
    $page = Livewire::test(ImportGeneralSongs::class)->instance();

    expect($page->warnings(['title' => 'Papum', 'album' => 'Papum - Single', 'release_date' => '1993-08-06']))
        ->toBe(['single/EP com ano antigo: confira o ano'])
        ->and($page->warnings(['title' => 'Papum', 'album' => 'Papum', 'release_date' => '2018-05-04']))->toBe([])
        ->and($page->warnings(['title' => 'MTV ao vivo', 'album' => 'Greatest Hits', 'release_date' => '2018-05-04']))
        ->toBe(['coletânea ou trilha: o ano pode ser mais novo', 'acústico que pode ter plateia']);
});
