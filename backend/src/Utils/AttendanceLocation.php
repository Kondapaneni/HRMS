<?php

namespace App\Utils;

final class AttendanceLocation
{
    public static function coordinates($lat, $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng) && is_finite((float)$lat) && is_finite((float)$lng)
            && abs((float)$lat) <= 90 && abs((float)$lng) <= 180;
    }
    public static function distance(float $lat, float $lng, float $a, float $b): float
    {
        $x = sin(deg2rad($a - $lat) / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($a)) * sin(deg2rad($b - $lng) / 2)
            ** 2;
        return 6371000 * 2 * asin(sqrt(max(0, min(1, $x))));
    }
    public static function inside($lat, $lng, array $fences): bool
    {
        if (!self::coordinates($lat, $lng)) {
            return false;
        }
        foreach ($fences as $f) {
            if (
                !self::coordinates($f['latitude'] ?? null, $f['longitude'] ?? null) ||
                !is_numeric($f['radius'] ?? null) || !is_finite((float)$f['radius']) || (float)$f['radius'] <= 0
            ) {
                continue;
            }
            if (
                self::distance(
                    (float)$lat,
                    (float)$lng,
                    (float)$f['latitude'],
                    (float)$f['longitude']
                ) <= (float)$f['radius']
            ) {
                return true;
            }
        }
        return false;
    }
}
