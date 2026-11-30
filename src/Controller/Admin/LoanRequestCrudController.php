<?php

namespace App\Controller\Admin;

use App\Entity\LoanRequest;
use App\Enum\RequestStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;

class LoanRequestCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return LoanRequest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Demande d’emprunt')
            ->setEntityLabelInPlural('Demandes d’emprunt')
            ->setPageTitle(Crud::PAGE_INDEX, 'Demandes d’emprunt')
            ->setDefaultSort(['requestedAt' => 'DESC'])
            ->setSearchFields(['client.email', 'client.lastName', 'edition.title', 'edition.isbn']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('client', 'Adhérent')->autocomplete();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('requestedLibrary', 'Bibliothèque souhaitée');
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(RequestStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield DateTimeField::new('requestedAt', 'Demandée le')->hideOnForm();
        yield TextareaField::new('notes', 'Notes')->hideOnIndex();
        yield AssociationField::new('processedBy', 'Traité par')->autocomplete()->hideOnForm();
        yield DateTimeField::new('processedAt', 'Traité le')->hideOnForm();
        yield DateTimeField::new('pickupExpiresAt', 'Retrait avant le')->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
