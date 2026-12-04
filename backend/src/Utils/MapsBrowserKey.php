<?php

namespace App\Utils;

final class MapsBrowserKey
{
    public static function value(): string
    {
        // The existing GOOGLE_MAPS_API_KEY is the separately configured browser key.
        // Never use the private geocoding credential for JavaScript Maps.
        $key = (string)($_ENV['GOOGLE_MAPS_API_KEY'] ?? getenv('GOOGLE_MAPS_API_KEY') ?: '');
        $serverKey = (string)($_ENV['GOOGLE_GEOCODING_API_KEY'] ?? getenv('GOOGLE_GEOCODING_API_KEY') ?: '');
        return $key !== '' && ($serverKey === '' || !hash_equals($serverKey, $key)) ? $key : '';
    }
}
