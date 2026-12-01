<?php

namespace App\Exception;

class DuplicateIsbnException extends BusinessRuleException
{
    public function __construct(string $isbn)
    {
        parent::__construct(sprintf('L\'ISBN %s est déjà présent dans le catalogue.', $isbn));
    }
}
