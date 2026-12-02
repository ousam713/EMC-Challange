<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\LoanRequest;
use App\Entity\Reservation;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\LoanStatus;
use App\Enum\RequestStatus;
use App\Enum\ReservationStatus;
use App\Enum\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\ColorScheme;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'stats' => [
                'Bibliothèques' => $this->count(Library::class),
                'Œuvres' => $this->count(Work::class),
                'Éditions' => $this->count(Edition::class),
                'Exemplaires' => $this->count(Copy::class),
                'Adhérents actifs' => $this->count(User::class, 'e.role = :role AND e.isActive = true', ['role' => UserRole::CLIENT->value]),
                'Prêts en cours' => $this->count(Loan::class, 'e.status IN (:statuses)', ['statuses' => [LoanStatus::ACTIVE->value, LoanStatus::OVERDUE->value]]),
                'Demandes en attente' => $this->count(LoanRequest::class, 'e.status = :status', ['status' => RequestStatus::PENDING->value]),
                'Réservations en attente' => $this->count(Reservation::class, 'e.status = :status', ['status' => ReservationStatus::WAITING->value]),
            ],
        ]);
    }

    public function configureAssets(): Assets
    {
        return Assets::new()
            ->addCssFile(Asset::new('css/admin.css'));
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Médiathèque — Back-office')
            ->setDefaultColorScheme(ColorScheme::LIGHT)
            ->renderContentMaximized();
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(LibraryCrudController::class, 'Bibliothèques', 'fa fa-building');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(AuthorCrudController::class, 'Auteurs', 'fa fa-user-pen');
        yield MenuItem::linkTo(EditionContributionCrudController::class, 'Contributions', 'fa fa-users');
        yield MenuItem::linkTo(PublisherCrudController::class, 'Éditeurs', 'fa fa-industry');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Catégories', 'fa fa-tags');
        yield MenuItem::linkTo(TagCrudController::class, 'Étiquettes', 'fa fa-tag');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkTo(LoanRequestCrudController::class, 'Demandes d’emprunt', 'fa fa-inbox');
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-book-open-reader');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-clock');
        yield MenuItem::linkTo(PenaltyCrudController::class, 'Pénalités', 'fa fa-coins');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck-fast');

        yield MenuItem::section('Comptes');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-user');
        yield MenuItem::linkTo(SubscriptionPlanCrudController::class, 'Formules', 'fa fa-id-card');
        yield MenuItem::linkTo(SubscriptionCrudController::class, 'Abonnements', 'fa fa-address-card');

        yield MenuItem::section('Pilotage');
        yield MenuItem::linkToRoute('Statistiques', 'fa fa-chart-line', 'admin_statistics');

        yield MenuItem::section('Paramètres');
        yield MenuItem::linkTo(SettingCrudController::class, 'Réglages', 'fa fa-gear');
    }

    /**
     * @param class-string $entityClass
     */
    private function count(string $entityClass, ?string $where = null, array $parameters = []): int
    {
        $dql = sprintf('SELECT COUNT(e.id) FROM %s e', $entityClass);
        if (null !== $where) {
            $dql .= ' WHERE '.$where;
        }

        $query = $this->entityManager->createQuery($dql);
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        return (int) $query->getSingleScalarResult();
    }
}
