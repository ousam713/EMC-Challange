<?php

namespace App\Exception;

use App\Enum\CopyStatus;

class InvalidCopyTransitionException extends \DomainException
{
    public static function from(CopyStatus $current, CopyStatus $target): self
    {
        return new self(sprintf(
            'Impossible de passer un exemplaire du statut "%s" au statut "%s".',
            $current->value,
            $target->value,
        ));
    }
}
