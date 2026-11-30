<?php

namespace App\Exception;

class DuplicateRequestException extends BusinessRuleException
{
    public function __construct(string $message = 'Une demande, un prêt ou une réservation est déjà en cours pour cette édition.')
    {
        parent::__construct($message);
    }
}
