<?php

namespace App\Utils;

final class PrivacyMask
{
    public static function phone($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $s = preg_replace('/\D/', '', (string)$value);
        if (strlen($s) < 5) {
            return 'XXXX';
        }
        return substr($s, 0, 2) . str_repeat('X', strlen($s) - 4) . substr($s, -2);
    }
    public static function address($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $s = (string)$value;
        if (strlen($s) < 6 || preg_match('/[^\x20-\x7e]/', $s)) {
            return '*****';
        }
        return substr($s, 0, 1) . str_repeat('*', strlen($s) - 5) . substr($s, -4);
    }
    public static function lead(array $row): array
    {
        if (array_key_exists('phone', $row)) {
            $row['phone'] = self::phone($row['phone']);
        }
        if (array_key_exists('address', $row)) {
            $row['address'] = self::address($row['address']);
        }
        return $row;
    }
}
