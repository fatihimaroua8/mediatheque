<?php

namespace App\Controller;

use App\Service\ImportCatalogueService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_BIBLIOTHECAIRE')]
class ImportController extends AbstractController
{
    #[Route('/biblio/import', name: 'app_biblio_import', methods: ['GET', 'POST'])]
    public function import(Request $request, ImportCatalogueService $import): Response
    {
        $resultats = null;
        $saisie = '';
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('import', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $saisie = (string) $request->request->get('isbns', '');
            $resultats = $import->importerLot($saisie);
        }

        return $this->render('biblio/import.html.twig', ['resultats' => $resultats, 'saisie' => $saisie, 'max' => ImportCatalogueService::MAX_LOT]);
    }
}
