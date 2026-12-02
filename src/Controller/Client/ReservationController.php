<?php

namespace App\Controller\Client;

use App\Entity\User;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use App\Repository\ReservationRepository;
use App\Security\Voter\ReservationVoter;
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
        private readonly EditionRepository $editionRepository,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/client/reservations', name: 'client_reservations_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $status = (string) $request->query->get('status', '');
        $q = (string) $request->query->get('q', '');
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 10;
        $paginator = $this->reservationRepository->paginateForClient($user, $status, $q, $page, $perPage);

        return $this->render('front/client/reservations/index.html.twig', [
            'reservations' => iterator_to_array($paginator),
            'status' => $status,
            'q' => $q,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/client/books/{id}/reserve', name: 'client_books_reserve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reserve(int $id, Request $request): Response
    {
        $edition = $this->editionRepository->find($id);
        if (null === $edition) {
            throw $this->createNotFoundException('Édition introuvable.');
        }

        if (!$this->isCsrfTokenValid('reserve_'.$edition->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('client_books_show', ['id' => $edition->getId()]);
        }

        $library = $this->libraryRepository->find((int) $request->request->get('library_id'));
        if (null === $library) {
            $this->addFlash('error', 'Bibliothèque de retrait invalide.');

            return $this->redirectToRoute('client_books_show', ['id' => $edition->getId()]);
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $this->reservationService->reserve($user, $edition, $library);
            $this->addFlash('success', 'Votre réservation a été enregistrée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('client_reservations_index');
    }

    #[Route('/client/reservations/{id}/cancel', name: 'client_reservations_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request): Response
    {
        $reservation = $this->reservationRepository->find($id);
        if (null === $reservation) {
            throw $this->createNotFoundException('Réservation introuvable.');
        }

        $this->denyAccessUnlessGranted(ReservationVoter::CANCEL, $reservation);

        if (!$this->isCsrfTokenValid('cancel_reservation_'.$reservation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('client_reservations_index');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $this->reservationService->cancel($reservation, $user);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('client_reservations_index');
    }
}
