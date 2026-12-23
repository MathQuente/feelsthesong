<?php

use App\Filament\Resources\Songs\Animes\ListAnimeSongs;
use App\Filament\Resources\Songs\Games\ListGameSongs;
use App\Models\Song;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    foreach (range(1, 35) as $i) {
        Song::create([
            'itunes_id' => $i, 'title' => $i === 1 ? 'Procurada' : "Faixa {$i}", 'artist' => 'Artista', 'album' => 'Disco',
            'genre' => 'Soundtrack', 'length' => 100, 'release_date' => '2010-01-01', 'preview_url' => 'https://example.com/a.m4a',
            'artwork_url' => 'https://example.com/a.jpg', 'category' => 'games', 'work' => 'Jogo', 'work_year' => 2010,
            'work_genre' => 'RPG', 'details' => [],
        ]);
    }
});

function onPage(object $list): int
{
    return (int) $list->instance()->getTablePage();
}

it('returns to the page it was on when the search is cleared', function (string $method, array $arguments) {
    $list = Livewire::test(ListGameSongs::class)->call('gotoPage', 3, 'page');

    // Typed in two goes: the page to return to is the one from before the first.
    $list->set('tableSearch', 'Proc')->set('tableSearch', 'Procurada');
    expect(onPage($list))->toBe(1);

    $list->{$method}(...$arguments);
    expect(onPage($list))->toBe(3);
})->with([
    'emptying the box' => ['set', ['tableSearch', '']],
    'the clear button' => ['call', ['resetTableSearch']],
]);

it('opens a list where it was left, search included', function () {
    Livewire::test(ListGameSongs::class)->call('gotoPage', 3, 'page');
    $again = Livewire::test(ListGameSongs::class);
    expect(onPage($again))->toBe(3);

    $again->set('tableSearch', 'Procurada');
    $back = Livewire::test(ListGameSongs::class)->assertSet('tableSearch', 'Procurada');
    expect(onPage($back))->toBe(1);

    $back->set('tableSearch', '');
    expect(onPage($back))->toBe(3);
});

it('keeps each list apart and obeys a page given in the address', function () {
    Livewire::test(ListGameSongs::class)->call('gotoPage', 3, 'page');

    expect(onPage(Livewire::test(ListAnimeSongs::class)))->toBe(1)
        ->and(onPage(Livewire::withQueryParams(['page' => 2])->test(ListGameSongs::class)))->toBe(2);
});

it('falls back to the last page when the remembered one is gone', function () {
    Livewire::test(ListGameSongs::class)->call('gotoPage', 4, 'page');
    Song::where('itunes_id', '>', 15)->delete();

    $list = Livewire::test(ListGameSongs::class);
    expect(onPage($list))->toBe(2)
        ->and($list->instance()->getTableRecords()->count())->toBe(5);
});
