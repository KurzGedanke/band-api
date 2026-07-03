<?php

namespace App\Controller\Admin;

use App\Entity\AutographSession;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;

class AutographSessionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return AutographSession::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            DateTimeField::new('startTime'),
            DateTimeField::new('endTime'),
            AssociationField::new('band'),
            AssociationField::new('signingPoint'),
        ];
    }
}
