<?php

namespace App\Utils;

final class AssessmentDeadline
{
    public const GRACE_SECONDS = 5;
    public static function assigned($json, string $user): bool
    {
        $ids = is_array($json) ? $json : json_decode((string)$json, true);
        return is_array($ids) && in_array($user, $ids, true);
    }
    public static function deadline(string $started, int $minutes): ?int
    {
        $epoch = strtotime($started);
        if ($epoch === false || $minutes < 0) {
            return null;
        }
        return $minutes === 0 ? 0 : $epoch + $minutes * 60;
    }
    public static function onTime(?int $deadline, int $now): bool
    {
        return $deadline !== null && ($deadline === 0 || $now <= $deadline + self::GRACE_SECONDS);
    }
    public static function answers(array $saved, $incoming, ?int $deadline, int $now): array
    {
        return is_array($incoming) && self::onTime($deadline, $now) ? $incoming : $saved;
    }
}
