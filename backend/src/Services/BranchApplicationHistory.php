<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

/** Branch application transfer/read-state and batched audit history. */
final class BranchApplicationHistory
{
    public static function batchAuditLogs(PDO $conn, array $rows): array
    {
        $appIds = [];
        $rowIds = [];
        foreach ($rows as $row) {
            $appIds[(string) ($row['application_id'] ?: $row['id'])] = true;
            $rowIds[(string) $row['id']] = true;
        }
        $appIds = array_keys($appIds);
        $rowIds = array_keys($rowIds);
        if ($appIds === [] && $rowIds === []) {
            return [];
        }
        $conditions = [];
        $params = [];
        if ($appIds !== []) {
            $conditions[] = 'application_id IN (' . implode(',', array_fill(0, count($appIds), '?')) . ')';
            $params = array_merge($params, $appIds);
        }
        if ($rowIds !== []) {
            $conditions[] = 'loan_application_id IN (' . implode(',', array_fill(0, count($rowIds), '?')) . ')';
            $params = array_merge($params, $rowIds);
        }
        $stmt = $conn->prepare(
            'SELECT id, application_id, loan_application_id, editor_name, editor_user_id, changes,
             changes_count, created_at FROM public.loan_application_audit_logs WHERE '
            . implode(' OR ', $conditions) . ' ORDER BY created_at ASC'
        );
        $stmt->execute($params);
        $logsByKey = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $log) {
            if (!empty($log['application_id'])) {
                $logsByKey['app:' . $log['application_id']][] = $log;
            }
            if (!empty($log['loan_application_id'])) {
                $logsByKey['row:' . $log['loan_application_id']][] = $log;
            }
        }
        return $logsByKey;
    }

    public static function resolveAuditLogs(array $logsByKey, mixed $appId, mixed $rowId): array
    {
        $matchKey1 = 'app:' . ($appId ?: (string) $rowId);
        $matchKey2 = 'row:' . $rowId;
        $seen = [];
        $logs = [];
        foreach (array_merge($logsByKey[$matchKey1] ?? [], $logsByKey[$matchKey2] ?? []) as $log) {
            if (isset($seen[$log['id']])) {
                continue;
            }
            $seen[$log['id']] = true;
            $logs[] = $log;
        }
        usort(
            $logs,
            static fn (array $a, array $b): int => strtotime($a['created_at']) <=> strtotime($b['created_at'])
        );
        foreach ($logs as &$log) {
            if (is_string($log['changes'])) {
                $log['changes'] = json_decode($log['changes'], true) ?: [];
            }
        }
        unset($log);
        return $logs;
    }

    public static function transferTimestamp(mixed $timeline): ?string
    {
        if (!is_array($timeline)) {
            return null;
        }
        $latestTransfer = null;
        foreach ($timeline as $event) {
            $stage = trim((string) ($event['stage'] ?? ($event['title'] ?? '')));
            if (stripos($stage, 'branch operations') !== false) {
                $latestTransfer = $event;
            }
        }
        $timestamp = $latestTransfer['timestamp'] ?? ($latestTransfer['created_at'] ?? null);
        if (!is_string($timestamp) || trim($timestamp) === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($timestamp))->format('Y-m-d H:i:s.uP');
        } catch (\Exception $error) {
            return null;
        }
    }

    public static function timestampKey(mixed $timestamp): ?string
    {
        if (!is_string($timestamp) || trim($timestamp) === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($timestamp))->format('U.u');
        } catch (\Exception $error) {
            return null;
        }
    }

    public static function isUnseen(mixed $receivedAt, mixed $lastSeenAt): bool
    {
        if (self::timestampKey($receivedAt) === null) {
            return false;
        }
        if (self::timestampKey($lastSeenAt) === null) {
            return true;
        }
        try {
            return new DateTimeImmutable($lastSeenAt) < new DateTimeImmutable($receivedAt);
        } catch (\Exception $error) {
            return true;
        }
    }
}
