<?php

namespace App\Config;

use PDO;
use PDOException;

class Database
{
    private static ?LoggingPDO $conn = null;

    public function getConnection(): ?LoggingPDO
    {
        if (self::$conn === null) {
            $required = ['DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
            $config = [];
            foreach ($required as $key) {
                $value = $_ENV[$key] ?? getenv($key);
                if (!is_string($value) || trim($value) === '') {
                    error_log('Database configuration missing: ' . $key);
                    throw new DatabaseUnavailableException();
                }
                $config[$key] = $value;
            }

            $host = $config['DB_HOST'];
            $port = $_ENV['DB_PORT'] ?? (getenv('DB_PORT') ?: '5432');
            $db_name = $config['DB_DATABASE'];
            $username = $config['DB_USERNAME'];
            $password = $config['DB_PASSWORD'];

            try {
                $sslMode=(string)($_ENV['DB_SSLMODE'] ?? (getenv('DB_SSLMODE') ?: 'require'));
                $sslRootCert=(string)($_ENV['DB_SSLROOTCERT'] ?? (getenv('DB_SSLROOTCERT') ?: ''));
                [$sslMode,$sslRootCert]=DatabaseConnectionPolicy::tlsSettings($host,$sslMode,$sslRootCert);
                $dsn=DatabaseConnectionPolicy::dsn($host,(string)$port,$db_name,$sslMode,$sslRootCert);
                self::$conn = new LoggingPDO($dsn, $username, $password);
                self::$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                self::$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                self::$conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
                self::$conn->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LoggingPDOStatement::class, []]);

                // Supabase's backend is server-mediated; restrict the effective DB role.
                // Prefer logging in directly as hrms_runtime once its credential is provisioned.
                if (DatabaseConnectionPolicy::isSupabase($host)) {
                    $identity=self::$conn->query('SELECT current_user AS effective_role,session_user AS login_role')->fetch();
                    if (($identity['login_role'] ?? '')==='postgres') {
                        self::$conn->exec('SET ROLE hrms_runtime');
                    } elseif (($identity['login_role'] ?? '')!=='hrms_runtime') {
                        throw new DatabaseUnavailableException();
                    }
                    $role=self::$conn->query('SELECT current_user')->fetchColumn();
                    if ($role!=='hrms_runtime') throw new DatabaseUnavailableException();
                    self::$conn->exec("SET search_path TO pg_catalog, public, pg_temp");
                    self::$conn->exec("SET statement_timeout TO '20s'");
                    self::$conn->exec("SET lock_timeout TO '5s'");
                    self::$conn->exec("SET idle_in_transaction_session_timeout TO '30s'");
                    self::$conn->exec("SET application_name TO 'hrms-api'");
                    error_log('Database security: restricted runtime role active; TLS mode '.$sslMode.
                        '; login role '.$identity['login_role']);
                }
            } catch (\Throwable $exception) {
                self::$conn = null;
                error_log('Database connection or security initialization failed (code ' . $exception->getCode() . ')');
                throw new DatabaseUnavailableException();
            }
        }

        return self::$conn;
    }
}
