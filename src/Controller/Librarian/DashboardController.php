<?php

namespace App\Controller\Librarian;

use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\LoanRequestRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/librarian/dashboard', name: 'librarian_dashboard', methods: ['GET'])]
    public function index(
        CopyRepository $copyRepository,
        LoanRepository $loanRepository,
        LoanRequestRepository $loanRequestRepository,
        ReservationRepository $reservationRepository,
        TransferRepository $transferRepository,
    ): Response {
        return $this->render('front/librarian/dashboard.html.twig', [
            'totalCopies' => $copyRepository->countAll(),
            'availableCopies' => $copyRepository->countByStatus(CopyStatus::AVAILABLE),
            'borrowedCopies' => $copyRepository->countByStatus(CopyStatus::BORROWED),
            'overdueLoans' => $loanRepository->countByStatus(\App\Enum\LoanStatus::OVERDUE),
            'overdueList' => \array_slice($loanRepository->findOverdue(), 0, 8),
            'pendingRequests' => $loanRequestRepository->findPending(null, 8),
            'readyReservations' => \array_slice($reservationRepository->findForIndex('ready'), 0, 8),
            'activeTransfers' => $transferRepository->countActive(),
        ]);
    }
}
