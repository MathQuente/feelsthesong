<?php

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');
});

function adminWith(?string $secret): User
{
    return User::factory()->create([
        'email' => 'dona@example.com',
        'password' => 'segredo-de-teste',
        'app_authentication_secret' => $secret,
    ]);
}

it('sends an admin without a second factor to set it up instead of the panel', function () {
    $response = $this->actingAs(adminWith(null))->get('/admin');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toEndWith('/admin');
});

it('stops at the second factor after the right password', function () {
    adminWith('JBSWY3DPEHPK3PXP');

    Livewire::test(Login::class)
        ->fillForm(['email' => 'dona@example.com', 'password' => 'segredo-de-teste'])
        ->call('authenticate');

    $this->assertGuest();
});

it('refuses a wrong code and takes the right one', function () {
    $user = adminWith('JBSWY3DPEHPK3PXP');
    $provider = AppAuthentication::make();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'dona@example.com', 'password' => 'segredo-de-teste'])
        ->call('authenticate')
        ->set('data.multiFactor.app.code', '000000')
        ->call('authenticate');
    $this->assertGuest();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'dona@example.com', 'password' => 'segredo-de-teste'])
        ->call('authenticate')
        ->set('data.multiFactor.app.code', $provider->getCurrentCode($user))
        ->call('authenticate');
    $this->assertAuthenticatedAs($user);
});

it('keeps the secret and the recovery codes encrypted and out of arrays', function () {
    $user = adminWith('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationRecoveryCodes(['abcd-1234']);

    $row = DB::table('users')->where('id', $user->id)->first();

    expect($row->app_authentication_secret)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($row->app_authentication_recovery_codes)->not->toContain('abcd-1234')
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBe(['abcd-1234'])
        ->and($user->fresh()->toArray())->not->toHaveKeys(['app_authentication_secret', 'app_authentication_recovery_codes']);
});

it('logs sign ins and failures without the e-mail or the password', function () {
    adminWith('JBSWY3DPEHPK3PXP');
    Log::spy();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ninguem@example.com', 'password' => 'chute'])
        ->call('authenticate');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'admin.login_failed'
        && $context['user_id'] === null
        && strlen($context['email_hash']) === 12
        && ! str_contains(json_encode($context), 'ninguem')
        && ! str_contains(json_encode($context), 'chute'));
});

it('logs the sign in and the sign out of an admin by id', function () {
    $user = adminWith('JBSWY3DPEHPK3PXP');
    Log::spy();

    $this->actingAs($user);
    event(new Illuminate\Auth\Events\Login('web', $user, false));
    event(new Logout('web', $user));

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'admin.login' && $context['user_id'] === $user->id && ! isset($context['email']))->once();
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'admin.logout' && $context['user_id'] === $user->id)->once();
});

it('logs a sign out that has no user without failing', function () {
    Log::spy();

    event(new Logout('web', null));

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'admin.logout' && $context['user_id'] === null)->once();
});

it('draws the avatar itself, so the content policy has nothing to block', function () {
    config(['admin.emails' => ['dona@example.com']]);
    Filament::setCurrentPanel('admin');

    $url = Filament::getUserAvatarUrl(User::factory()->make(['name' => '<b & c']));
    $svg = base64_decode(Str::after($url, 'data:image/svg+xml;base64,'));

    expect($url)->toStartWith('data:image/svg+xml;base64,')
        ->and(simplexml_load_string($svg))->not->toBeFalse()
        ->and(trim((string) simplexml_load_string($svg)->text))->toBe('BC');
});

it('links the logo and the icon over https behind the proxy', function () {
    $page = $this->get('/admin/login', ['X-Forwarded-Proto' => 'https'])->assertOk()->getContent();

    foreach (['favicon.svg', 'brand/logo.svg', 'brand/logo-dark.svg'] as $file) {
        expect($page)->toMatch("#https://[^\"']*/{$file}#")->not->toMatch("#http://[^\"']*/{$file}#");
    }
});
