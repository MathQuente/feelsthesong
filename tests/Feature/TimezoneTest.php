<?php

use Illuminate\Support\Facades\Date;

it('starts the day at midnight in Brasília', function () {
    // 02:59 UTC is still the previous evening there; the daily challenge turns a minute later.
    Date::setTestNow('2026-03-10 02:59:00 UTC');
    expect(today()->toDateString())->toBe('2026-03-09');

    Date::setTestNow('2026-03-10 03:00:00 UTC');
    expect(today()->toDateString())->toBe('2026-03-10');
});
