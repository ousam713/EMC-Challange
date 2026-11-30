<?php

namespace App\Controller\Admin;

use App\Entity\Work;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class WorkCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Œuvre')
            ->setEntityLabelInPlural('Œuvres')
            ->setPageTitle(Crud::PAGE_INDEX, 'Œuvres')
            ->setDefaultSort(['title' => 'ASC'])
            ->setSearchFields(['title', 'originalTitle', 'description']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('title', 'Titre');
        yield TextField::new('originalTitle', 'Titre original')->hideOnIndex();
        yield TextField::new('language', 'Langue')->hideOnIndex();
        yield IntegerField::new('firstPublicationYear', 'Première publication')->hideOnIndex();
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
    }
}
