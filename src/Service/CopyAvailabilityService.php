<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Exception\NoCopyAvailableException;
use App\Repository\CopyRepository;

class CopyAvailabilityService
{
    public function __construct(private readonly CopyRepository $copyRepository)
    {
    }

    public function availableAt(Edition $edition, Library $library): int
    {
        return $this->copyRepository->countAvailableForEditionAndLibrary($edition, $library);
    }

    public function availableTotal(Edition $edition): int
    {
        return $this->copyRepository->countAvailableForEdition($edition);
    }

    /**
     * @return array<int, int>
     */
    public function availabilityByLibrary(Edition $edition): array
    {
        return $this->copyRepository->availabilityByLibrary($edition);
    }

    public function findAvailableCopy(Edition $edition, Library $library, bool $lock = false): ?Copy
    {
        return $this->copyRepository->findAvailableForEditionAndLibrary($edition, $library, $lock);
    }

    public function findAnyAvailableCopy(Edition $edition, bool $lock = false): ?Copy
    {
        return $this->copyRepository->findAnyAvailableForEdition($edition, $lock);
    }

    public function requireAvailableCopy(Edition $edition, Library $library, bool $lock = false): Copy
    {
        $copy = $this->findAvailableCopy($edition, $library, $lock);

        if (null === $copy) {
            throw new NoCopyAvailableException();
        }

        return $copy;
    }

    /**
     * @return list<Library>
     */
    public function librariesWithAvailability(Edition $edition, iterable $libraries): array
    {
        $availability = $this->availabilityByLibrary($edition);
        $result = [];

        foreach ($libraries as $library) {
            if (($availability[$library->getId()] ?? 0) > 0) {
                $result[] = $library;
            }
        }

        return $result;
    }
}
