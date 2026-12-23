<?php

use App\Filament\Resources\SongRequests\ListSongRequests;
use App\Filament\Resources\SongRequests\SongRequestResource;
use App\Models\SongRequest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['email' => 'dona@example.com', 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
});

function wanted(string $title, string $status = SongRequest::NEW): SongRequest
{
    return SongRequest::create(['category' => 'games', 'title' => $title, 'status' => $status]);
}

it('keeps others away from the requests', function () {
    auth()->logout();
    $this->get('/admin/pedidos')->assertRedirect('/admin/login');

    $this->actingAs(User::factory()->create(['email' => 'outra@example.com']))->get('/admin/pedidos')->assertForbidden();
});

it('opens on the new requests and has the others behind tabs', function () {
    [$new, $added, $refused] = [wanted('Um'), wanted('Dois', SongRequest::ADDED), wanted('Três', SongRequest::REFUSED)];

    Livewire::test(ListSongRequests::class)
        ->assertCanSeeTableRecords([$new])
        ->assertCanNotSeeTableRecords([$added, $refused])
        ->assertTableColumnHidden('status')
        ->set('activeTab', SongRequest::ADDED)
        ->assertCanSeeTableRecords([$added])
        ->assertCanNotSeeTableRecords([$new, $refused])
        ->set('activeTab', SongRequest::REFUSED)
        ->assertCanSeeTableRecords([$refused])
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$new, $added, $refused])
        ->assertTableColumnVisible('status');
});

it('counts the new ones in the menu', function () {
    expect(SongRequestResource::getNavigationBadge())->toBeNull();

    wanted('Um');
    wanted('Dois');
    wanted('Três', SongRequest::ADDED);

    expect(SongRequestResource::getNavigationBadge())->toBe('2');
});

it('answers a request and takes the answer back', function (string $action, string $status) {
    $request = wanted('Um');

    $list = Livewire::test(ListSongRequests::class)->callAction(TestAction::make($action)->table($request));
    expect($request->refresh()->status)->toBe($status);

    $list->set('activeTab', 'all')
        ->assertActionHidden(TestAction::make('added')->table($request))
        ->assertActionHidden(TestAction::make('refused')->table($request))
        ->callAction(TestAction::make('restore')->table($request))
        ->assertActionHidden(TestAction::make('restore')->table($request));
    expect($request->refresh()->status)->toBe(SongRequest::NEW);
})->with([
    ['added', SongRequest::ADDED],
    ['refused', SongRequest::REFUSED],
]);

it('answers and deletes several at once', function () {
    $requests = collect([wanted('Um'), wanted('Dois')]);
    $kept = wanted('Três');

    $list = Livewire::test(ListSongRequests::class)
        ->selectTableRecords($requests->pluck('id')->all())
        ->callAction(TestAction::make('added')->table()->bulk());
    expect(SongRequest::where('status', SongRequest::ADDED)->pluck('id')->all())->toBe($requests->pluck('id')->all());

    $list->set('activeTab', 'all')
        ->selectTableRecords($requests->pluck('id')->all())
        ->callAction(TestAction::make('delete')->table()->bulk());
    expect(SongRequest::pluck('id')->all())->toBe([$kept->id]);
});

it('deletes one request', function () {
    $request = wanted('Um');

    Livewire::test(ListSongRequests::class)->callAction(TestAction::make('delete')->table($request));

    expect(SongRequest::count())->toBe(0);
});

it('shows what a visitor typed as text, never as markup', function () {
    SongRequest::create([
        'category' => 'games',
        'title' => '<script>alert("t")</script>',
        'detail' => '<img src=x onerror=alert(1)>',
        'note' => '<b onmouseover=alert(2)>n</b>',
    ]);

    Livewire::test(ListSongRequests::class)
        ->assertDontSeeHtml('<script>alert("t")')
        ->assertDontSeeHtml('<img src=x')
        ->assertDontSeeHtml('<b onmouseover')
        ->assertSeeHtml('&lt;script&gt;alert')
        ->assertSeeHtml('&lt;img src=x')
        ->assertSeeHtml('&lt;b onmouseover');
});

it('does not carry the page of one tab to another on the way back', function () {
    foreach (range(1, 25) as $i) {
        wanted("Novo {$i}");
        wanted("Feito {$i}", SongRequest::ADDED);
        wanted("Feito outra vez {$i}", SongRequest::ADDED);
    }

    Livewire::test(ListSongRequests::class)->call('gotoPage', 2, 'page');
    Livewire::test(ListSongRequests::class)->set('activeTab', 'all')->call('gotoPage', 4, 'page');

    // The list opens on the new ones, at the page the new ones were left.
    expect((int) Livewire::test(ListSongRequests::class)->instance()->getTablePage())->toBe(2);
});
