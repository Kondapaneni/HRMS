<?php

namespace App\Config;

final class DatabaseUnavailableException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Service temporarily unavailable. Please try again later.', 503);
    }
}
