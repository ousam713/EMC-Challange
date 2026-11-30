<?php

namespace App\Controller\Admin;

use App\Entity\Penalty;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class PenaltyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Penalty::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Pénalité')
            ->setEntityLabelInPlural('Pénalités')
            ->setPageTitle(Crud::PAGE_INDEX, 'Pénalités')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['client.email', 'client.lastName', 'reason']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('client', 'Adhérent')->autocomplete();
        yield AssociationField::new('loan', 'Prêt')->autocomplete()->hideOnIndex();
        yield ChoiceField::new('type', 'Type')->setChoices(PenaltyType::choices());
        yield IntegerField::new('amountCents', 'Montant (centimes)');
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(PenaltyStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield TextField::new('reason', 'Motif')->hideOnIndex();
        yield DateTimeField::new('settledAt', 'Réglée le')->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
