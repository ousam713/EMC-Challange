<?php

namespace App\Exception;

class NoCopyAvailableException extends BusinessRuleException
{
    public function __construct(string $message = "Aucun exemplaire n'est disponible pour cette édition dans cette bibliothèque.")
    {
        parent::__construct($message);
    }
}
