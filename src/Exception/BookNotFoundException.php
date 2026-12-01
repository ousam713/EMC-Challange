<?php

namespace App\Exception;

class BookNotFoundException extends BusinessRuleException
{
    public function __construct(string $isbn)
    {
        parent::__construct(sprintf('Aucune notice Open Library trouvée pour l\'ISBN %s.', $isbn));
    }
}
