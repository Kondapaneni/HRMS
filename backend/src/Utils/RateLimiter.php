<?php

namespace App\Utils;

use PDO;

class RateLimiter
{
    /**
     * Checks if the rate limit has been exceeded.
     *
     * @param PDO $conn Database connection
     * @param string $ip The IP address
     * @param string $action The action identifier
     * @param int $maxAttempts The maximum number of allowed attempts
     * @param int $windowMinutes The time window in minutes
     * @return bool True if allowed, False if limit exceeded
     */
    public static function checkLimit(PDO $conn, string $ip, string $action, int $maxAttempts, int $windowMinutes): bool
    {
        $stmt = $conn->prepare("
            SELECT COUNT(*) 
            FROM rate_limits 
            WHERE ip_address = :ip 
              AND action = :action 
              AND created_at > CURRENT_TIMESTAMP - INTERVAL '$windowMinutes minutes'
        ");
        $stmt->execute([
            'ip' => $ip,
            'action' => $action
        ]);

        $attempts = (int)$stmt->fetchColumn();
        return $attempts < $maxAttempts;
    }

    public static function reserve(
        PDO $conn,
        string $ip,
        string $action,
        int $maxAttempts,
        int $windowMinutes,
        ?string $subject = null
    ): bool {
        $maxAttempts = max(1, min(100, $maxAttempts));
        $windowMinutes = max(1, min(1440, $windowMinutes));
        $buckets = [$ip => $subject === null ? $maxAttempts : min(1000, $maxAttempts * 10)];
        if ($subject !== null) {
            $buckets['account:' . hash('sha256', strtolower(trim($subject)))] = $maxAttempts;
        }
        ksort($buckets);
        $conn->beginTransaction();
        try {
            // Separate statements after taking the lock ensure a fresh READ COMMITTED snapshot.
            $conn->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $lock = $conn->prepare('SELECT pg_advisory_xact_lock(hashtext(?),hashtext(?))');
            foreach ($buckets as $key => $limit) {
                $lock->execute([$action,$key]);
            }
            foreach ($buckets as $key => $limit) {
                if (!self::checkLimit($conn, $key, $action, $limit, $windowMinutes)) {
                    $conn->rollBack();
                    return false;
                }
            }
            foreach ($buckets as $key => $limit) {
                self::recordAttempt($conn, $key, $action);
            }
            $conn->commit();
            return true;
        } catch (\Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Gets the remaining time in seconds until the lockout expires.
     * Returns null if not locked out.
     */
    public static function getLockoutRemainingTime(
        PDO $conn,
        string $ip,
        string $action,
        int $maxAttempts,
        int $windowMinutes
    ): ?int {
        $stmt = $conn->prepare("
            SELECT created_at 
            FROM rate_limits 
            WHERE ip_address = :ip 
              AND action = :action 
              AND created_at > CURRENT_TIMESTAMP - INTERVAL '$windowMinutes minutes'
            ORDER BY created_at ASC
        ");
        $stmt->execute([
            'ip' => $ip,
            'action' => $action
        ]);

        $attempts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $count = count($attempts);

        if ($count < $maxAttempts) {
            return null;
        }

        // We need (count - maxAttempts + 1) attempts to expire to get below the limit.
        $targetIndex = $count - $maxAttempts;
        $targetAttemptTime = strtotime($attempts[$targetIndex]['created_at']);
        $unlockTime = $targetAttemptTime + ($windowMinutes * 60);
        $remaining = $unlockTime - time();

        return $remaining > 0 ? $remaining : null;
    }

    public static function remainingFor(
        PDO $conn,
        string $ip,
        string $action,
        int $maxAttempts,
        int $windowMinutes,
        string $subject
    ): int {
        $maxAttempts = max(1, min(100, $maxAttempts));
        $windowMinutes = max(1, min(1440, $windowMinutes));
        $account = 'account:' . hash('sha256', strtolower(trim($subject)));
        return max(
            1,
            self::getLockoutRemainingTime($conn, $account, $action, $maxAttempts, $windowMinutes) ?? 0,
            self::getLockoutRemainingTime($conn, $ip, $action, min(1000, $maxAttempts * 10), $windowMinutes) ?? 0
        );
    }

    /**
     * Records an attempt.
     */
    public static function recordAttempt(PDO $conn, string $ip, string $action): void
    {
        $stmt = $conn->prepare("
            INSERT INTO rate_limits (ip_address, action) 
            VALUES (:ip, :action)
        ");
        $stmt->execute([
            'ip' => $ip,
            'action' => $action
        ]);
    }

    /**
     * Clears all recorded attempts for a specific action and IP.
     */
    public static function clearAttempts(PDO $conn, string $ip, string $action): void
    {
        $stmt = $conn->prepare("
            DELETE FROM rate_limits 
            WHERE ip_address = :ip 
              AND action = :action
        ");
        $stmt->execute([
            'ip' => $ip,
            'action' => $action
        ]);
    }

    /**
     * Helper to get client IP.
     */
    public static function getClientIp(): string
    {
        // Never accept arbitrary forwarding headers as an authenticated client address.
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }
}
