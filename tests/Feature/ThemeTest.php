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

it('keeps the chosen theme whatever the date', function (string $theme) {
    $this->travelTo('2026-12-24 12:00:00');

    $this->withUnencryptedCookie('theme', $theme)
        ->get('/')
        ->assertSee("data-theme=\"{$theme}\"", false);
})->with(['system', 'light', 'dark', 'natal', 'anonovo', 'carnaval']);

it('ignores a theme that does not exist', function () {
    $this->travelTo('2026-11-30 12:00:00');

    $this->withUnencryptedCookie('theme', '"><script>')
        ->get('/')
        ->assertSee('data-theme="system"', false)
        ->assertDontSee('"><script>', false);
});
