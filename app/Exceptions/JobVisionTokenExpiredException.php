<?php

namespace App\Exceptions;

use RuntimeException;

class JobVisionTokenExpiredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('JobVision rejected the configured bearer token. Refresh it with the hidden prompt: php artisan jobvision:set-token, or reload JOBVISION_AUTH_TOKEN and run php artisan jobvision:set-token --from-env.');
    }
}
