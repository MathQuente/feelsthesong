<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('dresses for the date when nothing was chosen', function (string $date, string $theme) {
    $this->travelTo("{$date} 12:00:00");

    $this->get('/')->assertSee("data-theme=\"{$theme}\"", false);
})->with([
    'the day before December' => ['2026-11-30', 'system'],
    'first day of Christmas' => ['2026-12-01', 'natal'],
    'last day of Christmas' => ['2026-12-26', 'natal'],
    'first day of New Year' => ['2026-12-27', 'anonovo'],
    'last day of New Year' => ['2027-01-02', 'anonovo'],
    'after New Year' => ['2027-01-03', 'system'],
    'the day before Carnival 2027' => ['2027-01-29', 'system'],
    'first day of Carnival 2027' => ['2027-01-30', 'carnaval'],
    'Ash Wednesday 2027' => ['2027-02-10', 'carnaval'],
    'after Carnival 2027' => ['2027-02-11', 'system'],
    'first day of Carnival 2028, a leap year' => ['2028-02-19', 'carnaval'],
    'Ash Wednesday 2028' => ['2028-03-01', 'carnaval'],
    'after Carnival 2028' => ['2028-03-02', 'system'],
]);

it('turns the day at midnight in Brasília', function () {
    $this->travelTo('2026-12-01 02:59:00 UTC');

    $this->get('/')->assertSee('data-theme="system"', false);
});

it('keeps system, light and dark whatever the date', function (string $theme) {
    $this->travelTo('2026-12-24 12:00:00');

    $this->withUnencryptedCookie('theme', $theme)
        ->get('/')
        ->assertSee("data-theme=\"{$theme}\"", false);
})->with(['system', 'light', 'dark']);

it('keeps a seasonal theme chosen in its season', function (string $date, string $theme) {
    $this->travelTo("{$date} 12:00:00");

    $this->withUnencryptedCookie('theme', $theme)
        ->get('/')
        ->assertSee("data-theme=\"{$theme}\"", false);
})->with([
    ['2026-12-24', 'natal'],
    ['2026-12-31', 'anonovo'],
    ['2027-02-06', 'carnaval'],
]);

it('forgets a seasonal theme once its season is over', function (string $date, string $chosen, string $theme) {
    $this->travelTo("{$date} 12:00:00");

    $this->withUnencryptedCookie('theme', $chosen)
        ->get('/')
        ->assertSee("data-theme=\"{$theme}\"", false);
})->with([
    'Christmas during New Year' => ['2026-12-28', 'natal', 'anonovo'],
    'New Year during Christmas' => ['2026-12-24', 'anonovo', 'natal'],
    'Carnival during Christmas' => ['2026-12-24', 'carnaval', 'natal'],
    'Christmas out of any season' => ['2027-03-10', 'natal', 'system'],
]);

it('tells the picker which seasonal theme to offer', function () {
    $this->travelTo('2026-12-24 12:00:00');

    $this->get('/')->assertSee('data-season="natal"', false);
});

it('offers no seasonal theme out of season', function () {
    $this->travelTo('2027-03-10 12:00:00');

    $this->get('/')->assertSee('data-season=""', false);
});

it('ignores a theme that does not exist', function () {
    $this->travelTo('2026-11-30 12:00:00');

    $this->withUnencryptedCookie('theme', '"><script>')
        ->get('/')
        ->assertSee('data-theme="system"', false)
        ->assertDontSee('"><script>', false);
});
