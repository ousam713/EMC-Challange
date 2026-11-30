<?php

namespace App\Service;

use App\Entity\Edition;
use App\Entity\Library;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\LoanRepository;

class StatisticsService
{
    public function __construct(
        private readonly LoanRepository $loanRepository,
        private readonly EditionRepository $editionRepository,
        private readonly CopyRepository $copyRepository,
    ) {
    }

    public function period(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null): array
    {
        $total = $this->loanRepository->countInPeriod($from, $to, $library);
        $overdue = $this->loanRepository->countOverdueInPeriod($from, $to, $library);
        $duration = $this->loanRepository->averageDurationInPeriod($from, $to, $library);
        $copies = $this->copyRepository->countAll($library);

        return [
            'loans' => $total,
            'overdue' => $overdue,
            'late_rate' => $total > 0 ? round($overdue * 100 / $total, 1) : 0.0,
            'active_clients' => $this->loanRepository->countDistinctClientsInPeriod($from, $to, $library),
            'average_duration' => $duration['total'] > 0 ? round($duration['days'] / $duration['total'], 1) : 0.0,
            'rotation' => $copies > 0 ? round($total / $copies, 2) : 0.0,
            'copies' => $copies,
        ];
    }

    /**
     * @return list<array{editionId: int, title: string, loans: int}>
     */
    public function mostBorrowed(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null, int $limit = 10): array
    {
        return $this->loanRepository->mostBorrowedInPeriod($from, $to, $library, $limit);
    }

    /**
     * @return list<array{edition: Edition, copies: int, loans: int, rotation: float}>
     */
    public function rotationByEdition(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null, int $limit = 10): array
    {
        $rows = [];

        foreach ($this->loanRepository->mostBorrowedInPeriod($from, $to, $library, $limit) as $row) {
            $edition = $this->editionRepository->find($row['editionId']);
            if (null === $edition) {
                continue;
            }

            $copies = max(1, $this->copyRepository->countByEdition($edition));
            $rows[] = [
                'edition' => $edition,
                'copies' => $copies,
                'loans' => $row['loans'],
                'rotation' => round($row['loans'] / $copies, 2),
            ];
        }

        return $rows;
    }

    /**
     * @return list<Edition>
     */
    public function neverBorrowed(?Library $library = null, int $limit = 20): array
    {
        return $this->editionRepository->findNeverBorrowed($library, $limit);
    }

    /**
     * @return list<array{libraryId: int, name: string, loans: int}>
     */
    public function activityByLibrary(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->loanRepository->activityByLibraryInPeriod($from, $to);
    }
}
