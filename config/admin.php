<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin panel access
    |--------------------------------------------------------------------------
    |
    | Only these e-mails enter the panel at /admin, whatever users exist.
    | Set ADMIN_EMAILS as a comma separated list; empty lets nobody in.
    |
    */

    'emails' => array_values(array_filter(array_map(
        fn (string $email) => strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

];
