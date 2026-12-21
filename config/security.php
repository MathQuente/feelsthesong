<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Sent as report-only (the browser console lists what would be blocked)
    | until CSP_ENFORCE is true.
    |
    */

    'csp_enforce' => (bool) env('CSP_ENFORCE', false),

    'reverb_port' => (int) env('REVERB_PORT', 443),

];
