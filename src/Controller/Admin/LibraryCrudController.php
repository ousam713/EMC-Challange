<?php

namespace App\Controller\Admin;

use App\Entity\Library;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class LibraryCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Library::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Bibliothèque')
            ->setEntityLabelInPlural('Bibliothèques')
            ->setPageTitle(Crud::PAGE_INDEX, 'Bibliothèques')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['code', 'name', 'address']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('code', 'Code');
        yield TextField::new('name', 'Nom');
        yield TextField::new('address', 'Adresse')->hideOnIndex();
        yield TextField::new('phone', 'Téléphone')->hideOnIndex();
        yield TextareaField::new('openingHours', 'Horaires')->hideOnIndex();
        yield BooleanField::new('isActive', 'Active');
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
