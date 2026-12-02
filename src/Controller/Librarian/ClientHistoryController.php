<?php

namespace App\Controller\Librarian;

use App\Repository\LoanRepository;
use App\Repository\LoanRequestRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ClientHistoryController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly LoanRequestRepository $loanRequestRepository,
        private readonly LoanRepository $loanRepository,
    ) {
    }

    #[Route('/librarian/clients', name: 'librarian_clients_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $q = $request->query->get('q');
        $activeRaw = $request->query->get('active');
        $active = (null === $activeRaw || '' === $activeRaw) ? null : filter_var($activeRaw, FILTER_VALIDATE_BOOL);
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));
        $perPage = 20;
        $paginator = $this->userRepository->paginateClients($q, $active, $page, $perPage);

        return $this->render('front/librarian/clients/index.html.twig', [
            'clients' => iterator_to_array($paginator),
            'q' => $q,
            'active' => $active,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / $perPage),
        ]);
    }

    #[Route('/librarian/clients/{id}', name: 'librarian_clients_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $client = $this->userRepository->find($id);
        if (null === $client) {
            throw $this->createNotFoundException('Adhérent introuvable.');
        }

        return $this->render('front/librarian/clients/show.html.twig', [
            'client' => $client,
            'requests' => $this->loanRequestRepository->findForClient($client),
            'loans' => $this->loanRepository->findForClient($client),
        ]);
    }
}
