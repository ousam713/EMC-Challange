<?php

namespace App\Controller\Admin;

use App\Entity\EditionContribution;
use App\Enum\ContributionRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

class EditionContributionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return EditionContribution::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Contribution')
            ->setEntityLabelInPlural('Contributions')
            ->setPageTitle(Crud::PAGE_INDEX, 'Contributions')
            ->setDefaultSort(['edition' => 'ASC', 'position' => 'ASC'])
            ->setSearchFields(['edition.title', 'author.name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('author', 'Auteur')->autocomplete();
        yield ChoiceField::new('role', 'Rôle')->setChoices(ContributionRole::choices());
        yield IntegerField::new('position', 'Ordre');
    }
}
