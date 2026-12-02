<?php

namespace App\Controller\Client;

use App\Entity\LoanRequest;
use App\Entity\User;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use App\Repository\LoanRequestRepository;
use App\Security\Voter\LoanRequestVoter;
use App\Service\LoanRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LoanRequestController extends AbstractController
{
    public function __construct(
        private readonly LoanRequestRepository $loanRequestRepository,
        private readonly LoanRequestService $loanRequestService,
        private readonly EditionRepository $editionRepository,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/client/requests', name: 'client_requests_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $status = (string) $request->query->get('status', '');
        $q = (string) $request->query->get('q', '');
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 10;
        $paginator = $this->loanRequestRepository->paginateForClient($user, $status, $q, $page, $perPage);

        return $this->render('front/client/requests/index.html.twig', [
            'requests' => iterator_to_array($paginator),
            'status' => $status,
            'q' => $q,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/client/requests/{id}', name: 'client_requests_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $loanRequest = $this->loanRequestRepository->find($id);
        if (null === $loanRequest) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanRequestVoter::VIEW, $loanRequest);

        return $this->render('front/client/requests/show.html.twig', [
            'loanRequest' => $loanRequest,
        ]);
    }

    #[Route('/client/books/{id}/request', name: 'client_books_request', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function create(int $id, Request $request): Response
    {
        $edition = $this->editionRepository->find($id);
        if (null === $edition) {
            throw $this->createNotFoundException('Édition introuvable.');
        }

        if (!$this->isCsrfTokenValid('request_'.$edition->getId(), (string) $request->request->get('_token'))) {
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
            $this->loanRequestService->request($user, $edition, $library);
            $this->addFlash('success', 'Votre demande a été enregistrée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('client_requests_index');
    }

    #[Route('/client/requests/{id}/cancel', name: 'client_requests_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request): Response
    {
        $loanRequest = $this->loanRequestRepository->find($id);
        if (null === $loanRequest) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanRequestVoter::CANCEL, $loanRequest);

        if (!$this->isCsrfTokenValid('cancel_request_'.$loanRequest->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('client_requests_index');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $this->loanRequestService->cancel($loanRequest, $user);
            $this->addFlash('success', 'Demande annulée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('client_requests_index');
    }
}
