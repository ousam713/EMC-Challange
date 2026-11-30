<?php

namespace App\Controller\Admin;

use App\Entity\SubscriptionPlan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class SubscriptionPlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return SubscriptionPlan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Formule')
            ->setEntityLabelInPlural('Formules')
            ->setPageTitle(Crud::PAGE_INDEX, 'Formules d’abonnement')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('name', 'Nom');
        yield IntegerField::new('maxLoans', 'Prêts simultanés');
        yield IntegerField::new('loanDays', 'Durée de prêt (jours)');
        yield IntegerField::new('maxReservations', 'Réservations max');
        yield IntegerField::new('holdDays', 'Mise de côté (jours)');
        yield BooleanField::new('renewalAllowed', 'Prolongation autorisée');
        yield IntegerField::new('maxRenewals', 'Prolongations max')->hideOnIndex();
        yield IntegerField::new('renewalDays', 'Durée prolongée (jours)')->hideOnIndex();
        yield IntegerField::new('feeCents', 'Cotisation (centimes)')->hideOnIndex();
        yield BooleanField::new('isActive', 'Active');
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
