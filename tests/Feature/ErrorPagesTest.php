<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);
    Route::get('/quebra/{code}', fn (int $code) => abort($code))->middleware('web');
    Route::post('/quebra', fn () => abort(500));
});

it('draws every error in the look of the game', function (int $code, string $title) {
    $this->get("/quebra/{$code}")
        ->assertStatus($code)
        ->assertSee($title)
        ->assertSee('/brand/logo', false)
        ->assertDontSee('<script', false);
})->with([
    [403, 'Essa área é fechada'],
    [404, 'Essa faixa não existe'],
    [419, 'A página ficou parada tempo demais'],
    [429, 'Calma, foram muitas tentativas'],
    [500, 'Algo desafinou do nosso lado'],
    [503, 'Estamos afinando os instrumentos'],
    [405, 'Essa faixa não tocou'],
    [502, 'Algo desafinou do nosso lado'],
]);

it('answers an address that does not exist', function () {
    $this->get('/nao-existe')->assertNotFound()->assertSee('Essa faixa não existe')->assertSee('href="/play"', false);
});

it('is painted in the chosen theme, or else the season\'s', function () {
    $this->travelTo('2026-07-10');
    $this->withUnencryptedCookie(Theme::COOKIE, 'dark')->get('/nao-existe')->assertSee('data-theme="dark"', false)->assertSee('logo-dark.svg');

    $this->travelTo('2026-12-10');
    $this->withUnencryptedCookie(Theme::COOKIE, '')->get('/nao-existe')->assertSee('data-theme="natal"', false);
});

it('keeps the colours of the game in every theme', function () {
    $tokens = function (string $css): array {
        preg_match_all("/:root\[data-theme='(dark|natal|anonovo|carnaval)'\]\s*\{([^}]*)\}/", $css, $blocks, PREG_SET_ORDER);

        return collect($blocks)->mapWithKeys(function (array $block) {
            preg_match_all('/--(page|ink|muted|brand|action|on-action):\s*(#[0-9a-f]+)/', $block[2], $found);

            return [$block[1] => array_combine($found[1], $found[2])];
        })->all();
    };
    $game = $tokens(file_get_contents(resource_path('css/app.css')).file_get_contents(resource_path('css/festive.css')));
    $errors = $tokens(file_get_contents(resource_path('views/errors/page.blade.php')));

    expect($errors)->toHaveKeys(['dark', 'natal', 'anonovo', 'carnaval']);

    foreach ($game as $theme => $values) {
        // The dark block of the game leaves the button colours to :root, as the error page does.
        expect($errors[$theme])->toMatchArray($values);
    }
});

it('tries again on the same address, except after sending something', function () {
    $this->get('/quebra/500?a=1')->assertSee('href="/quebra/500?a=1"', false);
    $this->post('/quebra')->assertStatus(500)->assertSee('href="/"', false)->assertDontSee('href="/quebra"', false);
});

it('loads an error as a whole page when a link of the game leads to it', function () {
    $this->get('/nao-existe', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', url('/nao-existe'));
    $this->getJson('/nao-existe')->assertNotFound()->assertJsonStructure(['message']);
});

it('leaves a page that is refreshing itself where it is', function () {
    // Without the current version Inertia itself answers 409, whatever the status.
    $version = (string) app(HandleInertiaRequests::class)->version(request());

    $this->get('/quebra/500', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'Rooms/Index'])->assertStatus(500);
});
