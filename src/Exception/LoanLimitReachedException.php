<?php

namespace App\Exception;

class LoanLimitReachedException extends BusinessRuleException
{
    public function __construct(string $message = 'Le plafond de prêts simultanés est atteint.')
    {
        parent::__construct($message);
    }
}
