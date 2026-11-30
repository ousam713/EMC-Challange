<?php

namespace App\Exception;

class RenewalForbiddenException extends BusinessRuleException
{
    public function __construct(string $message = 'Cette prolongation est impossible.')
    {
        parent::__construct($message);
    }
}
