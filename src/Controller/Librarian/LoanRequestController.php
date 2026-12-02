<?php

namespace App\Controller\Librarian;

use App\Entity\LoanRequest;
use App\Entity\User;
use App\Repository\LibraryRepository;
use App\Repository\LoanRequestRepository;
use App\Security\Voter\LoanRequestVoter;
use App\Service\LoanRequestService;
use App\Service\LoanService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LoanRequestController extends AbstractController
{
    public function __construct(
        private readonly LoanRequestRepository $loanRequestRepository,
        private readonly LoanRequestService $loanRequestService,
        private readonly LoanService $loanService,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/librarian/requests', name: 'librarian_requests_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $library = $this->libraryRepository->find((int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT));
        $q = (string) $request->query->get('q', '');
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 20;
        $paginator = $this->loanRequestRepository->paginateForIndex($status, $library, $q, $page, $perPage);

        return $this->render('front/librarian/requests/index.html.twig', [
            'requests' => iterator_to_array($paginator),
            'libraries' => $this->libraryRepository->findActive(),
            'status' => $status,
            'libraryId' => $library?->getId() ?? 0,
            'q' => $q,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/librarian/requests/{id}', name: 'librarian_requests_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $loanRequest = $this->loanRequestRepository->find($id);
        if (null === $loanRequest) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanRequestVoter::VIEW, $loanRequest);

        return $this->render('front/librarian/requests/show.html.twig', [
            'loanRequest' => $loanRequest,
        ]);
    }

    #[Route('/librarian/requests/{id}/process', name: 'librarian_requests_process', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function process(int $id, Request $request): Response
    {
        $loanRequest = $this->loanRequestRepository->find($id);
        if (null === $loanRequest) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanRequestVoter::PROCESS, $loanRequest);

        if (!$this->isCsrfTokenValid('process_request_'.$loanRequest->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_requests_show', ['id' => $loanRequest->getId()]);
        }

        /** @var User $librarian */
        $librarian = $this->getUser();
        $status = (string) $request->request->get('status');

        try {
            match ($status) {
                'approved' => $this->loanRequestService->approve($loanRequest, $librarian),
                'rejected' => $this->loanRequestService->reject($loanRequest, $librarian, (string) $request->request->get('reason', '')),
                'canceled' => $this->loanRequestService->cancel($loanRequest, $librarian),
                default => throw new \DomainException('Statut inconnu.'),
            };
            $this->addFlash('success', 'Demande traitée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_requests_show', ['id' => $loanRequest->getId()]);
    }

    #[Route('/librarian/requests/{id}/checkout', name: 'librarian_requests_checkout', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function checkout(int $id, Request $request): Response
    {
        $loanRequest = $this->loanRequestRepository->find($id);
        if (null === $loanRequest) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanRequestVoter::VIEW, $loanRequest);

        if (!$this->isCsrfTokenValid('checkout_request_'.$loanRequest->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_requests_show', ['id' => $loanRequest->getId()]);
        }

        /** @var User $librarian */
        $librarian = $this->getUser();

        try {
            $this->loanService->checkout($loanRequest, $librarian);
            $this->addFlash('success', 'Prêt enregistré.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_requests_show', ['id' => $loanRequest->getId()]);
    }

    #[Route('/librarian/requests/{id}/details', name: 'librarian_requests_details', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function details(int $id): JsonResponse
    {
        $loanRequest = $this->loanRequestRepository->find($id);
        if (null === $loanRequest) {
            return $this->json(['success' => false, 'message' => 'Demande introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $this->denyAccessUnlessGranted(LoanRequestVoter::VIEW, $loanRequest);

        $history = [];
        foreach ($loanRequest->getStatusHistory() as $entry) {
            $history[] = [
                'status' => $entry->getStatus()->value,
                'created_at' => $entry->getCreatedAt()->format(\DATE_ATOM),
                'actor' => $entry->getActor()?->getFullName(),
                'comment' => $entry->getComment(),
            ];
        }

        return $this->json([
            'success' => true,
            'request' => [
                'id' => $loanRequest->getId(),
                'status' => $loanRequest->getStatus()->value,
                'client' => $loanRequest->getClient()?->getFullName(),
                'edition' => $loanRequest->getEdition()?->getTitle(),
                'library' => $loanRequest->getRequestedLibrary()?->getName(),
                'requested_at' => $loanRequest->getRequestedAt()->format(\DATE_ATOM),
                'pickup_expires_at' => $loanRequest->getPickupExpiresAt()?->format(\DATE_ATOM),
                'assigned_copy' => $loanRequest->getAssignedCopy()?->getInventoryCode(),
            ],
            'history' => $history,
        ]);
    }
}
