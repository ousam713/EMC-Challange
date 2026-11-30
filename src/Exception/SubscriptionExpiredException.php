<?php

namespace App\Exception;

class SubscriptionExpiredException extends BusinessRuleException
{
    public function __construct(string $message = "L'abonnement de l'adhérent n'est pas actif.")
    {
        parent::__construct($message);
    }
}
