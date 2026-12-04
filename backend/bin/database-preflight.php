<?php

require __DIR__ . '/../vendor/autoload.php';
try {
    Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
    $host = (string)($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '');
    if (App\Config\DatabaseConnectionPolicy::isSupabase($host)) {
        $conn = (new App\Config\Database())->getConnection();
        $row = $conn->query('SELECT current_user AS effective_role, session_user AS login_role')->fetch();
        if (($row['effective_role'] ?? '') !== 'app_runtime' || ($row['login_role'] ?? '') !== 'app_runtime') {
            throw new RuntimeException('Incorrect role');
        }
        $conn->query('SELECT 1 FROM public.global_settings LIMIT 1')->fetchColumn();
        fwrite(STDOUT, (
            'Database startup preflight passed: verified TLS, restricted runtime role and settings '
            . "access.\n"
        ));
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Database startup preflight failed; deployment cannot start.\n");
    exit(1);
}
