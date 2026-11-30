<?php

namespace App\Exception;

class UnpaidPenaltyException extends BusinessRuleException
{
    public function __construct(string $message = 'Une pénalité impayée bloque ce prêt.')
    {
        parent::__construct($message);
    }
}
