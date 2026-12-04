<?php

declare(strict_types=1);

namespace App\Utils;

/** Bounded integer pagination for list endpoints; preserves explicit offset precedence. */
final class Pagination
{
    public static function bounds(array $params, int $default = 50, int $max = 100, int $min = 1): array
    {
        $read = static function ($value, int $fallback): int {
            if (is_int($value)) {
                return $value;
            }
            if (!is_string($value) || !preg_match('/\A-?[0-9]+\z/', $value)) {
                return $fallback;
            }
            return (int)$value;
        };
        $requested = $read($params['limit'] ?? null, $default);
        $limit = $requested < $min ? $default : min($requested, $max);
        if (isset($params['offset'])) {
            $offset = max(0, $read($params['offset'], 0));
        } else {
            $page = max(1, $read($params['page'] ?? null, 1));
            $offset = min($page - 1, intdiv(PHP_INT_MAX, $limit)) * $limit;
        }
        return [$limit,$offset];
    }
}
