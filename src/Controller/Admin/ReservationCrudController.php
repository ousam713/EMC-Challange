<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

class ReservationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setPageTitle(Crud::PAGE_INDEX, 'Réservations')
            ->setDefaultSort(['reservedAt' => 'ASC'])
            ->setSearchFields(['client.email', 'client.lastName', 'edition.title']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('client', 'Adhérent')->autocomplete();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('library', 'Bibliothèque');
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(ReservationStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield IntegerField::new('queuePosition', 'Position')->hideOnForm();
        yield DateTimeField::new('reservedAt', 'Réservée le')->hideOnForm();
        yield DateTimeField::new('readyAt', 'Prête le')->hideOnForm();
        yield DateTimeField::new('readyUntil', 'Retrait avant le')->hideOnForm();
        yield AssociationField::new('fulfilledLoan', 'Prêt associé')->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
