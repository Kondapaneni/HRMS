<?php

namespace App\Config;

use PDOStatement;

class LoggingPDOStatement extends PDOStatement
{
    // Important: we cannot override constructor of PDOStatement directly without a lot of care
    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        LoggingPDO::$queryCount++;
        $start = microtime(true);
        $result = parent::execute($params);
        LoggingPDO::$queryTimeMs += (microtime(true) - $start) * 1000;
        return $result;
    }
}
