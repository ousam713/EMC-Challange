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
        $active = $request->query->has('active') ? $request->query->getBoolean('active') : null;

        return $this->render('front/librarian/clients/index.html.twig', [
            'clients' => $this->userRepository->findClients($q, $active),
            'q' => $q,
            'active' => $active,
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
