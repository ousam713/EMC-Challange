<?php

namespace App\Controller\Librarian;

use App\Entity\User;
use App\Repository\CopyRepository;
use App\Repository\LibraryRepository;
use App\Repository\TransferRepository;
use App\Service\TransferService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TransferController extends AbstractController
{
    public function __construct(
        private readonly TransferRepository $transferRepository,
        private readonly TransferService $transferService,
        private readonly CopyRepository $copyRepository,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/librarian/transfers', name: 'librarian_transfers_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $library = $this->libraryRepository->find((int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT));
        $q = (string) $request->query->get('q', '');
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 20;
        $paginator = $this->transferRepository->paginateForIndex($library, $status, $q, $page, $perPage);

        return $this->render('front/librarian/transfers/index.html.twig', [
            'transfers' => iterator_to_array($paginator),
            'libraries' => $this->libraryRepository->findActive(),
            'status' => $status,
            'libraryId' => $library?->getId() ?? 0,
            'q' => $q,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/librarian/transfers', name: 'librarian_transfers_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('create_transfer', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_transfers_index');
        }

        $copy = $this->copyRepository->find($request->request->getInt('copy_id'));
        $toLibrary = $this->libraryRepository->find($request->request->getInt('to_library_id'));

        if (null === $copy || null === $toLibrary) {
            $this->addFlash('error', 'Exemplaire ou bibliothèque invalide.');

            return $this->redirectToRoute('librarian_transfers_index');
        }

        /** @var User $librarian */
        $librarian = $this->getUser();

        try {
            $this->transferService->request($copy, $toLibrary, $librarian);
            $this->addFlash('success', 'Transfert demandé.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_transfers_index');
    }

    #[Route('/librarian/transfers/{id}/{action}', name: 'librarian_transfers_transition', requirements: ['id' => '\d+', 'action' => 'approve|ship|receive|cancel'], methods: ['POST'])]
    public function transition(int $id, string $action, Request $request): Response
    {
        $transfer = $this->transferRepository->find($id);
        if (null === $transfer) {
            throw $this->createNotFoundException('Transfert introuvable.');
        }

        if (!$this->isCsrfTokenValid('transfer_'.$transfer->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_transfers_index');
        }

        try {
            match ($action) {
                'approve' => $this->transferService->approve($transfer),
                'ship' => $this->transferService->ship($transfer),
                'receive' => $this->transferService->receive($transfer),
                'cancel' => $this->transferService->cancel($transfer),
                default => throw new \DomainException('Action inconnue.'),
            };
            $this->addFlash('success', 'Transfert mis à jour.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_transfers_index');
    }
}
