<?php

namespace App\Controller\Admin;

use App\Entity\SigningPoint;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class SigningPointCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return SigningPoint::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('name'),
            TextField::new('slug')
                ->setFormTypeOption('disabled', true)
                ->setHelp('Auto-generated from the name; used in API URLs.')
                ->hideWhenCreating(),
            TextField::new('location'),
            AssociationField::new('festival'),
            AssociationField::new('autographSessions'),
        ];
    }
}
