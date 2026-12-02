<?php

namespace App\Controller\Librarian;

use App\Entity\User;
use App\Repository\LibraryRepository;
use App\Repository\ReservationRepository;
use App\Security\Voter\ReservationVoter;
use App\Service\LoanService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ReservationController extends AbstractController
{
    public function __construct(
        private readonly ReservationRepository $reservationRepository,
        private readonly ReservationService $reservationService,
        private readonly LoanService $loanService,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/librarian/reservations', name: 'librarian_reservations_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $library = $this->libraryRepository->find((int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT));
        $q = (string) $request->query->get('q', '');
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 20;
        $paginator = $this->reservationRepository->paginateForIndex($status, $library, $q, $page, $perPage);

        return $this->render('front/librarian/reservations/index.html.twig', [
            'reservations' => iterator_to_array($paginator),
            'libraries' => $this->libraryRepository->findActive(),
            'status' => $status,
            'libraryId' => $library?->getId() ?? 0,
            'q' => $q,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/librarian/reservations/{id}/fulfil', name: 'librarian_reservations_fulfil', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function fulfil(int $id, Request $request): Response
    {
        $reservation = $this->reservationRepository->find($id);
        if (null === $reservation) {
            throw $this->createNotFoundException('Réservation introuvable.');
        }

        $this->denyAccessUnlessGranted(ReservationVoter::VIEW, $reservation);

        if (!$this->isCsrfTokenValid('fulfil_reservation_'.$reservation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_reservations_index');
        }

        /** @var User $librarian */
        $librarian = $this->getUser();

        try {
            $this->loanService->checkoutReservation($reservation, $librarian);
            $this->addFlash('success', 'Réservation honorée et prêt créé.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_reservations_index');
    }

    #[Route('/librarian/reservations/{id}/expire', name: 'librarian_reservations_expire', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function expire(int $id, Request $request): Response
    {
        $reservation = $this->reservationRepository->find($id);
        if (null === $reservation) {
            throw $this->createNotFoundException('Réservation introuvable.');
        }

        $this->denyAccessUnlessGranted(ReservationVoter::VIEW, $reservation);

        if (!$this->isCsrfTokenValid('expire_reservation_'.$reservation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_reservations_index');
        }

        try {
            $this->reservationService->expire($reservation);
            $this->addFlash('success', 'Réservation expirée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_reservations_index');
    }
}
