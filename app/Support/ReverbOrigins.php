<?php

namespace App\Support;

/** The hostnames Reverb accepts websocket connections from (it matches the host of the Origin header only). */
class ReverbOrigins
{
    /** @return list<string> */
    public static function from(string $override, string $appUrl, bool $production): array
    {
        $listed = array_values(array_filter(array_map('trim', explode(',', $override))));

        if ($listed !== []) {
            return $listed;
        }

        $host = parse_url($appUrl, PHP_URL_HOST);

        // Locally a phone on the network reaches this computer by its address, not by APP_URL.
        return $production && is_string($host) && $host !== '' ? [$host] : ['*'];
    }
}
