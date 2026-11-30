<?php

namespace App\Exception;

class AccountInactiveException extends BusinessRuleException
{
    public function __construct(string $message = 'Le compte est désactivé.')
    {
        parent::__construct($message);
    }
}
