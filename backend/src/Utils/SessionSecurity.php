<?php

namespace App\Utils;

use PDO;
use Firebase\JWT\JWT;

final class SessionSecurity
{
    public static function issue(PDO $conn, array $user, $timeout, bool $mfa = false, bool $pending = false): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? (getenv('JWT_SECRET') ?: '');
        if (!is_string($secret) || trim($secret) === '') {
            throw new \RuntimeException('Authentication unavailable.');
        }
        $minutes = $pending ? 5 : ($timeout === 'never' ? 1440 : max(1, min(1440, (int)$timeout)));
        $version = (string)$user['auth_version'];
        $sid = bin2hex(random_bytes(32));
        $exp = time() + $minutes * 60;
        $purpose = $pending ? 'mfa_pending' : 'access';
        $stmt = $conn->prepare('INSERT INTO auth_sessions (token_id,user_id,auth_version,purpose,expires_at)
            SELECT ?,id,auth_version,?,to_timestamp(?) FROM users
            WHERE id=? AND auth_version=? AND "isActive"=true AND role=? AND email=?');
        $stmt->execute([$sid,$purpose,$exp,$user['id'],$version,$user['role'],$user['email']]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Account changed; sign in again.');
        }
        return JWT::encode(['iss' => 'acme_hrms','iat' => time(),'exp' => $exp,'type' => $purpose,
            'id' => $user['id'],'email' => $user['email'],'role' => $user['role'],'jti' => $sid,
            'ver' => $version,'mfa' => $mfa,'transport' => $pending ? 'challenge' : 'cookie'], $secret, 'HS256');
    }

    public static function consumeTotp(
        PDO $conn,
        string $userId,
        string $secret,
        string $code,
        bool $confirmed = true
    ): bool {
        if (!preg_match('/\A[0-9]{6}\z/', $code)) {
            return false;
        }
        $now = time();
        $counter = null;
        for ($delta = -1; $delta <= 1; $delta++) {
            $at = $now + $delta * 30;
            if (hash_equals(TotpHelper::generateCode($secret, $at), $code)) {
                $candidate = intdiv($at, 30);
                $counter = max($counter ?? 0, $candidate);
            }
        }
        if ($counter === null) {
            return false;
        }
        $stmt = $conn->prepare((
            'UPDATE mfa_secrets SET last_used_step=? WHERE user_id=? AND secret=? AND confirmed=? AND '
            . '(last_used_step IS NULL OR last_used_step<?)'
        ));
        $stmt->execute([$counter,$userId,$secret,$confirmed ? 'true' : 'false',$counter]);
        return $stmt->rowCount() === 1;
    }

    public static function valid(PDO $conn, object $token, string $purpose, bool $consume = false): bool
    {
        if (
            ($token->iss ?? '') !== 'acme_hrms' || ($token->type ?? '') !== $purpose ||
            ($purpose === 'access' && ($token->transport ?? '') !== 'cookie') ||
            !is_string($token->jti ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $token->jti) ||
            !is_string($token->id ?? null) || !preg_match(
                '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i',
                $token->id
            ) ||
            !is_string($token->ver ?? null) || !ctype_digit($token->ver)
        ) {
            return false;
        }
        $stmt = $conn->prepare('SELECT 1 FROM auth_sessions s JOIN users u ON u.id=s.user_id
            WHERE s.token_id=? AND s.user_id=? AND s.purpose=? AND s.revoked_at IS NULL
            AND s.expires_at>now() AND s.auth_version=u.auth_version AND u.auth_version=?
            AND u."isActive"=true AND u.role=? AND u.email=?');
        $stmt->execute([$token->jti,$token->id,$purpose,$token->ver,$token->role ?? '',$token->email ?? '']);
        if (!$stmt->fetchColumn()) {
            return false;
        }
        if ($consume) {
            $take = $conn->prepare((
                'UPDATE auth_sessions s SET revoked_at=now() FROM users u WHERE s.token_id=? AND '
                . 's.user_id=u.id AND s.revoked_at IS NULL AND s.expires_at>now() AND '
                . 's.auth_version=u.auth_version AND u."isActive"=true'
            ));
            $take->execute([$token->jti]);
            return $take->rowCount() === 1;
        }
        return true;
    }
}
