<?php

use App\Support\ReverbOrigins;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends the hardening headers on pages, the admin login and unknown urls', function (string $url) {
    $response = test()->get($url);

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($response->headers->get('Content-Security-Policy-Report-Only'))->toContain("frame-ancestors 'none'")->toContain("object-src 'none'");
})->with(['/', '/admin/login', '/nao-existe', '/up']);

it('only asks for https from now on when the request is secure', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');

    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('reports the policy until it is enforced', function () {
    $this->get('/')->assertHeaderMissing('Content-Security-Policy');

    config(['security.csp_enforce' => true]);

    $this->get('/')->assertHeader('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
});

it('allows scripts evaluated at runtime only in the admin panel', function () {
    expect($this->get('/')->headers->get('Content-Security-Policy-Report-Only'))->not->toContain('unsafe-eval')->not->toContain('bunny');
    expect($this->get('/admin/login')->headers->get('Content-Security-Policy-Report-Only'))->toContain("'unsafe-eval'")->toContain('fonts.bunny.net');
});

it('lets the websocket of the page host through the policy', function () {
    expect($this->get('https://jogo.example/')->headers->get('Content-Security-Policy-Report-Only'))->toContain('wss://jogo.example');
});

it('limits the websocket origins to the site in production', function () {
    expect(ReverbOrigins::from('', 'https://jogo.example:8443/x', true))->toBe(['jogo.example'])
        ->and(ReverbOrigins::from('a.example, *.b.example', 'https://jogo.example', true))->toBe(['a.example', '*.b.example'])
        ->and(ReverbOrigins::from('', 'http://localhost:8000', false))->toBe(['*'])
        ->and(ReverbOrigins::from('', '', true))->toBe(['*']);
});
