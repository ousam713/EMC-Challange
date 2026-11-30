<?php

namespace App\Controller\Admin;

use App\Entity\Loan;
use App\Enum\LoanStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

class LoanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Prêt')
            ->setEntityLabelInPlural('Prêts')
            ->setPageTitle(Crud::PAGE_INDEX, 'Prêts')
            ->setDefaultSort(['borrowedAt' => 'DESC'])
            ->setSearchFields(['copy.inventoryCode', 'client.email', 'client.lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('loanRequest', 'Demande')->autocomplete()->hideOnIndex();
        yield AssociationField::new('copy', 'Exemplaire')->autocomplete();
        yield AssociationField::new('client', 'Adhérent')->autocomplete();
        yield AssociationField::new('pickupLibrary', 'Retiré à');
        yield AssociationField::new('returnLibrary', 'Rendu à');
        yield DateTimeField::new('borrowedAt', 'Emprunté le')->hideOnForm();
        yield DateTimeField::new('dueAt', 'À rendre le')->hideOnForm();
        yield DateTimeField::new('returnedAt', 'Rendu le')->hideOnForm();
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(LoanStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield IntegerField::new('renewalCount', 'Prolongations')->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
    }
}
