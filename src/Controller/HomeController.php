<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\UserRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        return match ($user->getRole()) {
            UserRole::ADMIN => $this->redirectToRoute('admin'),
            UserRole::LIBRARIAN => $this->redirectToRoute('librarian_dashboard'),
            UserRole::CLIENT => $this->redirectToRoute('client_dashboard'),
        };
    }
}
