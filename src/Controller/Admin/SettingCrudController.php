<?php

namespace App\Controller\Admin;

use App\Entity\Setting;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class SettingCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Setting::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réglage')
            ->setEntityLabelInPlural('Réglages')
            ->setPageTitle(Crud::PAGE_INDEX, 'Réglages généraux')
            ->setDefaultSort(['id' => 'ASC'])
            ->setSearchFields(['currency']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield IntegerField::new('loanDurationMaxDays', 'Durée de prêt max (jours)');
        yield IntegerField::new('maxConcurrentLoans', 'Prêts simultanés max');
        yield IntegerField::new('reservationHoldDays', 'Mise de côté (jours)');
        yield IntegerField::new('penaltyPerLateDayCents', 'Pénalité par jour (centimes)');
        yield TextField::new('currency', 'Devise');
        yield DateTimeField::new('updatedAt', 'Mis à jour le')->onlyOnDetail();
    }
}
