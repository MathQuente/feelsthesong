<?php

use Laravel\Reverb\Contracts\ApplicationProvider;

it('refuses client events and limits the websocket connections and messages', function () {
    $app = app(ApplicationProvider::class)->all()->first();

    expect($app->acceptClientEventsFrom())->toBe('none')
        ->and($app->maxConnections())->toBe(500)
        ->and($app->rateLimiting())->toMatchArray(['enabled' => true, 'max_attempts' => 60, 'decay_seconds' => 60]);
});

/** The first application of the config file, read again with the variable set. */
function reverbAppWith(string $variable, string $value): array
{
    $previous = $_SERVER[$variable] ?? null;
    $_SERVER[$variable] = $value;

    try {
        return (require config_path('reverb.php'))['apps']['apps'][0];
    } finally {
        if ($previous === null) {
            unset($_SERVER[$variable]);
        } else {
            $_SERVER[$variable] = $previous;
        }
    }
}

it('keeps the limits when a variable is set but empty', function () {
    expect(reverbAppWith('REVERB_APP_MAX_CONNECTIONS', '')['max_connections'])->toBe(500)
        ->and(reverbAppWith('REVERB_APP_RATE_LIMITING_ENABLED', '')['rate_limiting']['enabled'])->toBeTrue();
});

it('changes or removes the limits only when told to', function () {
    expect(reverbAppWith('REVERB_APP_MAX_CONNECTIONS', '7')['max_connections'])->toBe(7)
        ->and(reverbAppWith('REVERB_APP_MAX_CONNECTIONS', '0')['max_connections'])->toBeNull()
        ->and(reverbAppWith('REVERB_APP_RATE_LIMITING_ENABLED', 'false')['rate_limiting']['enabled'])->toBeFalse()
        ->and(reverbAppWith('REVERB_APP_RATE_LIMITING_ENABLED', '0')['rate_limiting']['enabled'])->toBeFalse();
});
