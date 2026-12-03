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
                $dsn = "pgsql:host={$host};port={$port};dbname={$db_name};connect_timeout=5";
                self::$conn = new LoggingPDO($dsn, $username, $password);
                self::$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                self::$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                self::$conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
                self::$conn->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LoggingPDOStatement::class, []]);
            } catch (PDOException $exception) {
                self::$conn = null;
                error_log('Database connection failed (SQLSTATE ' . $exception->getCode() . ')');
                throw new DatabaseUnavailableException();
            }
        }

        return self::$conn;
    }
}
