<?php

namespace App\Exception;

class TransferException extends BusinessRuleException
{
    public function __construct(string $message = 'Ce transfert ne peut pas être traité.')
    {
        parent::__construct($message);
    }
}
