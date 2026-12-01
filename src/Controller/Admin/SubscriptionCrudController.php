<?php

namespace App\Controller\Admin;

use App\Entity\Subscription;
use App\Enum\SubscriptionStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;

class SubscriptionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Subscription::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Abonnement')
            ->setEntityLabelInPlural('Abonnements')
            ->setPageTitle(Crud::PAGE_INDEX, 'Abonnements')
            ->setDefaultSort(['startsAt' => 'DESC'])
            ->setSearchFields(['client.email', 'client.lastName', 'plan.name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('client', 'Adhérent')->autocomplete();
        yield AssociationField::new('plan', 'Formule');
        yield DateField::new('startsAt', 'Début');
        yield DateField::new('endsAt', 'Fin');
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(SubscriptionStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
    }
}
