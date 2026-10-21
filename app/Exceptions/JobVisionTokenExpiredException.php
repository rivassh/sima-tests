<?php

namespace App\Exceptions;

use RuntimeException;

class JobVisionTokenExpiredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('JobVision API token has expired or is about to expire. Please refresh the token using: php artisan jobvision:set-token {token}');
    }
}
