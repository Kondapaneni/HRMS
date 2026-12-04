<?php

namespace App\Utils;

final class SafeError
{
    // Only application validation errors may be displayed. Database and internal
    // exceptions must never be reflected, including in legacy 400 responses.
    public static function message(\Throwable $error): string
    {
        if ($error instanceof \InvalidArgumentException) {
            $message = $error->getMessage();
            if (
                strlen($message) <= 240 && !preg_match((
                '/SQLSTATE|stack '
                . 'trace|PDOException|\\/var\\/www|[a-z]:\\\\|password=|postgres(?:ql)?:\\/\\//i'
                ), $message)
            ) {
                return $message;
            }
        }
        error_log('Request failed: ' . get_class($error));
        return 'Unable to complete the request. Please try again.';
    }
}
