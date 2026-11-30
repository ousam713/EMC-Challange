<?php

namespace App\Controller\Client;

use App\Entity\User;
use App\Enum\LoanStatus;
use App\Enum\RequestStatus;
use App\Repository\LoanRepository;
use App\Repository\LoanRequestRepository;
use App\Repository\ReservationRepository;
use App\Service\PenaltyService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/client/dashboard', name: 'client_dashboard', methods: ['GET'])]
    public function index(
        LoanRepository $loanRepository,
        LoanRequestRepository $loanRequestRepository,
        ReservationRepository $reservationRepository,
        PenaltyService $penaltyService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $requests = $loanRequestRepository->findForClient($user);
        $loans = $loanRepository->findForClient($user);

        $overdue = 0;
        foreach ($loans as $loan) {
            if (LoanStatus::OVERDUE === $loan->getStatus()) {
                ++$overdue;
            }
        }

        $returned = 0;
        $pending = 0;
        foreach ($requests as $request) {
            if (RequestStatus::RETURNED === $request->getStatus()) {
                ++$returned;
            }
            if (RequestStatus::PENDING === $request->getStatus()) {
                ++$pending;
            }
        }

        return $this->render('front/client/dashboard.html.twig', [
            'borrowed' => $loanRepository->countOpenForClient($user),
            'pending' => $pending,
            'returned' => $returned,
            'overdue' => $overdue,
            'recent' => \array_slice($requests, 0, 5),
            'readyReservations' => $reservationRepository->findReadyForClient($user),
            'unpaidCents' => $penaltyService->unpaidTotalCents($user),
        ]);
    }
}
