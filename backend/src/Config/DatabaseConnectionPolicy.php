<?php

namespace App\Config;

final class DatabaseConnectionPolicy
{
    public static function isSupabase(string $host): bool
    {
        return str_ends_with(strtolower($host), '.supabase.co') ||
            str_ends_with(strtolower($host), '.pooler.supabase.com');
    }

    public const SUPABASE_CA = '/usr/local/share/hrms/supabase-root-ca.crt';

    public static function tlsSettings(string $host, string $configuredMode, string $configuredCert): array
    {
        // Supabase must authenticate its server identity even if an old env var says "require".
        if (self::isSupabase($host)) {
            return ['verify-full',self::SUPABASE_CA];
        }
        return [$configuredMode,$configuredCert];
    }

    public static function dsn(
        string $host,
        string $port,
        string $database,
        string $sslMode = 'require',
        string $rootCert = ''
    ): string {
        if (
            !preg_match('/\A[a-zA-Z0-9._-]+\z/', $host) ||
            !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535 ||
            !preg_match('/\A[a-zA-Z0-9_-]+\z/', $database)
        ) {
            throw new DatabaseUnavailableException();
        }
        if (!in_array($sslMode, ['require','verify-ca','verify-full'], true)) {
            throw new DatabaseUnavailableException();
        }
        // SET ROLE and audit context require a session pool, not a transaction pool.
        if (str_ends_with(strtolower($host), '.pooler.supabase.com')) {
            $port = '5432';
        }
        $dsn = "pgsql:host={$host};port={$port};dbname={$database};connect_timeout=5;sslmode={$sslMode}";
        if ($rootCert !== '') {
            if (!preg_match('/\A\/[a-zA-Z0-9._\/-]+\z/', $rootCert) || !is_readable($rootCert)) {
                throw new DatabaseUnavailableException();
            }
            $dsn .= ';sslrootcert=' . $rootCert;
        }
        if ($sslMode !== 'require' && $rootCert === '') {
            throw new DatabaseUnavailableException();
        }
        return $dsn;
    }

    /** Apply the same five session safeguards in one round trip. */
    public static function applySessionSettings(\PDO $conn): void
    {
        $stmt = $conn->query("SELECT
            pg_catalog.set_config('search_path','pg_catalog, public, pg_temp',false),
            pg_catalog.set_config('statement_timeout','20s',false),
            pg_catalog.set_config('lock_timeout','5s',false),
            pg_catalog.set_config('idle_in_transaction_session_timeout','30s',false),
            pg_catalog.set_config('application_name','hrms-api',false)");
        if ($stmt === false || $stmt->fetch(\PDO::FETCH_NUM) === false) {
            throw new DatabaseUnavailableException();
        }
        $stmt->closeCursor();
    }
}
