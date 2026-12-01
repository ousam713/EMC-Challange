<?php

namespace App\Service\OpenLibrary;

use App\Exception\BookNotFoundException;
use App\Exception\MetadataProviderException;

interface BookMetadataProvider
{
    /**
     * @throws BookNotFoundException
     * @throws MetadataProviderException
     */
    public function lookup(string $isbn): BookMetadata;
}
