<?php

use Illuminate\Support\Facades\DB;

// Called every 10 minutes to keep the site awake: a query would keep the database awake too.
it('answers the health check without touching the database', function () {
    config(['session.driver' => 'database', 'cache.default' => 'database']);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->get('/up')->assertOk();

    expect($queries)->toBe(0);
});
