<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        // Option 1. You can make your dashboard redirect to some common page of your backend
        //
        // $adminUrlGenerator = $this->container->get(AdminUrlGenerator::class);
        // return $this->redirect($adminUrlGenerator->setController(OneOfYourCrudController::class)->generateUrl());

        // Option 2. You can make your dashboard redirect to different pages depending on the user
        //
        // if ('jane' === $this->getUser()->getUsername()) {
        //     return $this->redirect('...');
        // }

        // Option 3. You can render some custom template to display a proper dashboard with widgets, etc.
        // (tip: it's easier if your template extends from @EasyAdmin/page/content.html.twig)
        //
        return $this->render('admin/dashboard/index.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Band Api');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
        yield MenuItem::linkTo(BandCrudController::class, 'Band', 'fa fa-microphone');
        yield MenuItem::linkTo(FestivalCrudController::class, 'Festival', 'fa fa-calendar');
        yield MenuItem::linkTo(StageCrudController::class, 'Stage', 'fa fa-masks-theater');
        yield MenuItem::linkTo(TimeSlotCrudController::class, 'Time Slots', 'fa fa-timeline');
        yield MenuItem::linkTo(SigningPointCrudController::class, 'Signing Points', 'fa fa-location-dot');
        yield MenuItem::linkTo(AutographSessionCrudController::class, 'Autograph Sessions', 'fa fa-pen-nib');
        yield MenuItem::linkTo(UserCrudController::class, 'Users', 'fa fa-user');
    }
}
