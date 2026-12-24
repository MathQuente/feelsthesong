<?php

use App\Filament\Resources\Songs\Games\CreateGameSong;
use App\Models\Song;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    Http::fake(['itunes.apple.com/search*' => Http::response(['results' => array_map(fn (int $i) => [
        'trackId' => $i, 'trackName' => "Faixa {$i}.", 'artistName' => 'Compositor', 'previewUrl' => "https://example.com/{$i}.m4a",
    ], range(1, 45))])]);
});

function listed(object $page): array
{
    preg_match_all('/Faixa \d+\./', html_entity_decode(strip_tags($page->html())), $found);

    return $found[0];
}

it('shows twenty results at a time until the end, starting over for another name', function () {
    $page = Livewire::test(CreateGameSong::class)->fillForm(['itunes_search' => 'compositor']);

    expect(listed($page))->toHaveCount(20);
    $page->assertSee('20 de 45')->call('showMoreItunes');
    expect(listed($page))->toHaveCount(40);
    $page->call('showMoreItunes')->assertDontSee('Ver mais');
    expect(listed($page))->toHaveCount(45);

    $page->set('data.itunes_search', 'outro nome');
    expect(listed($page))->toHaveCount(20);
    Http::assertSent(fn (Request $request) => (int) $request['limit'] === 200);
});

it('puts the songs already in the catalogue at the end', function () {
    Song::create(['itunes_id' => 1, 'title' => 'T', 'artist' => 'A', 'album' => 'A', 'genre' => 'Rock', 'length' => 200, 'release_date' => '1990-01-01', 'preview_url' => 'https://example.com/a', 'category' => 'games']);

    $page = Livewire::test(CreateGameSong::class)->fillForm(['itunes_search' => 'compositor']);

    expect(listed($page)[0])->toBe('Faixa 2.');
    $page->call('showMoreItunes')->call('showMoreItunes');
    expect(listed($page)[44])->toBe('Faixa 1.');
});
