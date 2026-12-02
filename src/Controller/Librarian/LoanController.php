<?php

namespace App\Controller\Librarian;

use App\Entity\User;
use App\Repository\LibraryRepository;
use App\Repository\LoanRepository;
use App\Security\Voter\LoanVoter;
use App\Service\LoanService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LoanController extends AbstractController
{
    public function __construct(
        private readonly LoanRepository $loanRepository,
        private readonly LoanService $loanService,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/librarian/loans', name: 'librarian_loans_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $library = $this->libraryRepository->find((int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT));
        $q = (string) $request->query->get('q', '');
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 20;
        $paginator = $this->loanRepository->paginateForIndex($status, $library, $q, $page, $perPage);

        return $this->render('front/librarian/loans/index.html.twig', [
            'loans' => iterator_to_array($paginator),
            'libraries' => $this->libraryRepository->findActive(),
            'status' => $status,
            'libraryId' => $library?->getId() ?? 0,
            'q' => $q,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/librarian/loans/{id}/return', name: 'librarian_loans_return', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function returnLoan(int $id, Request $request): Response
    {
        $loan = $this->loanRepository->find($id);
        if (null === $loan) {
            throw $this->createNotFoundException('Prêt introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanVoter::RETURN, $loan);

        if (!$this->isCsrfTokenValid('return_loan_'.$loan->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_loans_index');
        }

        /** @var User $librarian */
        $librarian = $this->getUser();
        $returnLibrary = $this->libraryRepository->find($request->request->getInt('return_library_id'));

        try {
            $this->loanService->returnLoan($loan, $librarian, $returnLibrary);
            $this->addFlash('success', 'Retour enregistré.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_loans_index');
    }

    #[Route('/librarian/loans/{id}/renew', name: 'librarian_loans_renew', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renew(int $id, Request $request): Response
    {
        $loan = $this->loanRepository->find($id);
        if (null === $loan) {
            throw $this->createNotFoundException('Prêt introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanVoter::RENEW, $loan);

        if (!$this->isCsrfTokenValid('renew_loan_'.$loan->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_loans_index');
        }

        /** @var User $librarian */
        $librarian = $this->getUser();

        try {
            $this->loanService->renew($loan, $librarian);
            $this->addFlash('success', 'Prêt prolongé.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_loans_index');
    }

    #[Route('/librarian/loans/{id}/lost', name: 'librarian_loans_lost', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function lost(int $id, Request $request): Response
    {
        return $this->closeAsUnavailable($id, $request, true);
    }

    #[Route('/librarian/loans/{id}/damaged', name: 'librarian_loans_damaged', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function damaged(int $id, Request $request): Response
    {
        return $this->closeAsUnavailable($id, $request, false);
    }

    private function closeAsUnavailable(int $id, Request $request, bool $lost): Response
    {
        $loan = $this->loanRepository->find($id);
        if (null === $loan) {
            throw $this->createNotFoundException('Prêt introuvable.');
        }

        $this->denyAccessUnlessGranted(LoanVoter::RETURN, $loan);

        $tokenName = ($lost ? 'lost_loan_' : 'damaged_loan_').$loan->getId();
        if (!$this->isCsrfTokenValid($tokenName, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_loans_index');
        }

        /** @var User $librarian */
        $librarian = $this->getUser();
        $amountCents = (int) round(((float) $request->request->get('amount_euros', 0)) * 100);
        $reason = (string) $request->request->get('reason', '');

        try {
            if ($lost) {
                $this->loanService->markLost($loan, $librarian, $amountCents, $reason ?: null);
            } else {
                $this->loanService->markDamaged($loan, $librarian, $amountCents, $reason ?: null);
            }
            $this->addFlash('success', 'Prêt clôturé et pénalité enregistrée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('librarian_loans_index');
    }
}
