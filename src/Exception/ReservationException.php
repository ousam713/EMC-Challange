<?php

namespace App\Exception;

class ReservationException extends BusinessRuleException
{
    public function __construct(string $message = 'Cette réservation ne peut pas être traitée.')
    {
        parent::__construct($message);
    }
}
