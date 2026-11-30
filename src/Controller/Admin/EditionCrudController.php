<?php

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Enum\EditionFormat;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

class EditionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Édition')
            ->setEntityLabelInPlural('Éditions')
            ->setPageTitle(Crud::PAGE_INDEX, 'Éditions')
            ->setDefaultSort(['title' => 'ASC'])
            ->setSearchFields(['title', 'subtitle', 'isbn'])
            ->showEntityActionsInlined();
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('title', 'Titre');
        yield TextField::new('subtitle', 'Sous-titre')->hideOnIndex();
        yield TextField::new('isbn', 'ISBN');
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield AssociationField::new('publisher', 'Éditeur')->autocomplete();
        yield ChoiceField::new('format', 'Format')->setChoices(EditionFormat::choices());
        yield DateField::new('publicationDate', 'Publication')->hideOnIndex();
        yield IntegerField::new('numberOfPages', 'Pages')->hideOnIndex();
        yield TextField::new('language', 'Langue')->hideOnIndex();
        yield UrlField::new('coverUrl', 'Couverture')->hideOnIndex();
        yield AssociationField::new('categories', 'Catégories')->autocomplete()->hideOnIndex();
        yield AssociationField::new('tags', 'Étiquettes')->autocomplete()->hideOnIndex();
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
