<?php

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;

class TransferCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Transfert')
            ->setEntityLabelInPlural('Transferts')
            ->setPageTitle(Crud::PAGE_INDEX, 'Transferts entre sites')
            ->setDefaultSort(['requestedAt' => 'DESC'])
            ->setSearchFields(['copy.inventoryCode', 'fromLibrary.name', 'toLibrary.name', 'notes']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('copy', 'Exemplaire')->autocomplete();
        yield AssociationField::new('fromLibrary', 'Depuis');
        yield AssociationField::new('toLibrary', 'Vers');
        yield AssociationField::new('requestedBy', 'Demandé par')->autocomplete();
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(TransferStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield DateTimeField::new('requestedAt', 'Demandé le')->hideOnForm();
        yield DateTimeField::new('shippedAt', 'Expédié le')->hideOnForm();
        yield DateTimeField::new('receivedAt', 'Reçu le')->hideOnForm();
        yield TextareaField::new('notes', 'Notes')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
    }
}
