<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\LoanRequestRepository;
use App\Repository\PenaltyRepository;
use App\Repository\ReservationRepository;
use App\Enum\UserRole;
use App\Repository\SubscriptionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'profile_show', methods: ['GET'])]
    public function show(
        SubscriptionRepository $subscriptionRepository,
        PenaltyRepository $penaltyRepository,
        LoanRequestRepository $loanRequestRepository,
        ReservationRepository $reservationRepository,
        ClockInterface $clock,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $subscription = null;
        $penalties = [];
        $requests = [];
        $reservations = [];
        $unpaidCents = 0;

        if (UserRole::CLIENT === $user->getRole()) {
            $subscription = $subscriptionRepository->findActiveForClient($user, $clock->now());
            $penalties = $penaltyRepository->findForClient($user);
            $requests = \array_slice($loanRequestRepository->findForClient($user), 0, 5);
            $reservations = $reservationRepository->findForClient($user);
            $unpaidCents = $penaltyRepository->unpaidTotalCents($user);
        }

        return $this->render('front/profile.html.twig', [
            'user' => $user,
            'subscription' => $subscription,
            'penalties' => $penalties,
            'requests' => $requests,
            'reservations' => $reservations,
            'unpaidCents' => $unpaidCents,
        ]);
    }
}
