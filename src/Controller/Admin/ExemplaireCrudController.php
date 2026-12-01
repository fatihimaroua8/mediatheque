<?php

namespace App\Controller\Admin;

use App\Entity\Exemplaire;
use App\Enum\StatutExemplaire;
use App\Enum\TypeDocument;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\EnumType;

class ExemplaireCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Exemplaire::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setSearchFields(['codeBarre', 'edition.oeuvre.titre'])->setDefaultSort(['id' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('codeBarre');
        yield AssociationField::new('edition');
        yield AssociationField::new('siteOrigine');
        yield AssociationField::new('siteActuel');
        yield Field::new('statut')->setFormType(EnumType::class)->setFormTypeOption('class', StatutExemplaire::class)
            ->setFormTypeOption('choice_label', fn (StatutExemplaire $s) => $s->value)->formatValue(fn ($v) => $v?->value);
    }
}
