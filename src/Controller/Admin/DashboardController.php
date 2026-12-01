<?php

namespace App\Controller\Admin;

use App\Entity\Adherent;
use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Formule;
use App\Entity\Oeuvre;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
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
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Médiathèques · Back-office');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Accueil', 'fa fa-home');
        yield MenuItem::linkToRoute('Comptoir', 'fa fa-cash-register', 'app_biblio');
        yield MenuItem::linkToRoute('Statistiques', 'fa fa-chart-bar', 'app_stats');
        yield MenuItem::linkToRoute('Catalogue public', 'fa fa-globe', 'app_catalogue');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkToCrud('Œuvres', 'fa fa-book', Oeuvre::class);
        yield MenuItem::linkToCrud('Éditions', 'fa fa-barcode', Edition::class);
        yield MenuItem::linkToCrud('Exemplaires', 'fa fa-copy', Exemplaire::class);

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkToCrud('Adhérents', 'fa fa-users', Adherent::class);
        yield MenuItem::linkToCrud('Pénalités', 'fa fa-euro-sign', Penalite::class);

        yield MenuItem::section('Circulation (lecture seule)');
        yield MenuItem::linkToCrud('Prêts', 'fa fa-exchange-alt', Pret::class);
        yield MenuItem::linkToCrud('Réservations', 'fa fa-clock', Reservation::class);

        yield MenuItem::section('Administration')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToCrud('Sites', 'fa fa-building', Site::class)->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToCrud('Formules', 'fa fa-id-card', Formule::class)->setPermission('ROLE_ADMIN');
    }
}
