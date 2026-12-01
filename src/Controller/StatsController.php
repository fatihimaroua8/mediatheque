<?php

namespace App\Controller;

use App\Service\StatistiquesService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_BIBLIOTHECAIRE')]
class StatsController extends AbstractController
{
    #[Route('/stats', name: 'app_stats')]
    public function index(StatistiquesService $stats): Response
    {
        return $this->render('stats/index.html.twig', [
            'indicateurs' => $stats->indicateurs(),
            'rotation' => $stats->tauxRotation(),
            'top' => $stats->plusEmpruntes(),
            'jamais' => $stats->jamaisEmpruntes(),
        ]);
    }
}
