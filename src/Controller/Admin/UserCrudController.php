<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\SubscriptionService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\Length;

class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SubscriptionService $subscriptionService,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setPageTitle(Crud::PAGE_INDEX, 'Utilisateurs')
            ->setDefaultSort(['lastName' => 'ASC', 'firstName' => 'ASC'])
            ->setSearchFields(['firstName', 'lastName', 'email']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield EmailField::new('email', 'Email');
        yield ChoiceField::new('role', 'Rôle')->setChoices(UserRole::choices())->renderAsBadges();
        yield BooleanField::new('isActive', 'Actif');

        $password = TextField::new('plainPassword', 'Mot de passe')
            ->onlyOnForms()
            ->setFormTypeOption('attr', ['autocomplete' => 'new-password'])
            ->setHelp('Laisser vide pour conserver le mot de passe actuel.');
        if (Crud::PAGE_NEW === $pageName) {
            $password
                ->setRequired(true)
                ->setFormTypeOption('constraints', [
                    new Length(min: 8, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.'),
                ]);
        }
        yield $password;

        yield DateTimeField::new('lastLoginAt', 'Dernière connexion')->onlyOnDetail();
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof User) {
            $this->hashPlainPassword($entityInstance);
        }

        parent::persistEntity($entityManager, $entityInstance);

        if ($entityInstance instanceof User) {
            $this->provisionSubscription($entityInstance);
        }
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof User) {
            $this->hashPlainPassword($entityInstance);
        }

        parent::updateEntity($entityManager, $entityInstance);

        if ($entityInstance instanceof User) {
            $this->provisionSubscription($entityInstance);
        }
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof User) {
            if ($entityInstance === $this->getUser()) {
                $this->addFlash('danger', 'Vous ne pouvez pas supprimer votre propre compte.');

                return;
            }

            if (UserRole::ADMIN === $entityInstance->getRole()) {
                $this->addFlash('danger', 'Un compte administrateur ne peut pas être supprimé.');

                return;
            }
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    private function provisionSubscription(User $user): void
    {
        $subscription = $this->subscriptionService->provisionDefaultForClient($user);

        if (null !== $subscription) {
            $this->addFlash('success', sprintf(
                'Un abonnement « %s » a été activé pour %s.',
                $subscription->getPlan()?->getName() ?? 'Découverte',
                $user->getFullName(),
            ));
        }
    }

    private function hashPlainPassword(User $user): void
    {
        $plainPassword = $user->getPlainPassword();
        if (null !== $plainPassword && '' !== $plainPassword) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        }

        $user->eraseCredentials();
    }
}
