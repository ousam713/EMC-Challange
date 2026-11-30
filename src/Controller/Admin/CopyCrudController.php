<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class CopyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Exemplaire')
            ->setEntityLabelInPlural('Exemplaires')
            ->setPageTitle(Crud::PAGE_INDEX, 'Exemplaires')
            ->setDefaultSort(['inventoryCode' => 'ASC'])
            ->setSearchFields(['inventoryCode', 'shelfLocation']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('inventoryCode', 'Code inventaire');
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('library', 'Bibliothèque');
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(CopyStatus::choices())
            ->renderAsBadges()
            ->hideOnForm();
        yield ChoiceField::new('condition', 'État')->setChoices(CopyCondition::choices());
        yield TextField::new('shelfLocation', 'Emplacement')->hideOnIndex();
        yield DateField::new('acquiredAt', 'Acquis le')->hideOnIndex();
        yield TextareaField::new('notes', 'Notes')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
    }
}
