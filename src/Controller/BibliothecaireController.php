<?php

namespace App\Controller;

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Service\PretService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Comptoir du bibliothécaire : prêts, retours, réceptions de transferts. */
#[IsGranted('ROLE_BIBLIOTHECAIRE')]
#[Route('/biblio')]
class BibliothecaireController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly PretService $prets)
    {
    }

    #[Route('', name: 'app_biblio')]
    public function comptoir(): Response
    {
        $maintenant = new \DateTimeImmutable();

        return $this->render('biblio/comptoir.html.twig', [
            'sites' => $this->em->getRepository(Site::class)->findAll(),
            'enRetard' => $this->em->createQuery('SELECT p FROM ' . Pret::class . ' p WHERE p.dateRetour IS NULL AND p.dateEcheance < :n ORDER BY p.dateEcheance ASC')
                ->setParameter('n', $maintenant, \Doctrine\DBAL\Types\Types::DATETIME_IMMUTABLE)->setMaxResults(30)->getResult(),
            'transferts' => $this->em->createQuery('SELECT r FROM ' . Reservation::class . ' r JOIN r.exemplaire x WHERE r.statut = :s AND x.statut = :xs ORDER BY r.creeLe ASC')
                ->setParameter('s', StatutReservation::A_RETIRER)->setParameter('xs', StatutExemplaire::EN_TRANSIT)->getResult(),
            'aRetirer' => $this->em->getRepository(Reservation::class)->findBy(['statut' => StatutReservation::A_RETIRER], ['dateLimiteRetrait' => 'ASC'], 30),
        ]);
    }

    #[Route('/emprunter', name: 'app_biblio_emprunter', methods: ['POST'])]
    public function emprunter(Request $request): Response
    {
        $this->csrf($request, 'biblio');
        $adherent = $this->em->find(Adherent::class, $request->request->getInt('adherent'));
        $exemplaire = $this->em->getRepository(Exemplaire::class)->findOneBy(['codeBarre' => trim((string) $request->request->get('code'))]);
        if ($adherent === null || $exemplaire === null) {
            $this->addFlash('error', 'Adhérent ou code-barres introuvable.');
        } else {
            $this->executer(function () use ($adherent, $exemplaire) {
                $pret = $this->prets->emprunter($adherent, $exemplaire);

                return sprintf('Prêt enregistré pour %s, retour avant le %s.', $adherent, $pret->getDateEcheance()->format('d/m/Y'));
            });
        }

        return $this->redirectToRoute('app_biblio');
    }

    #[Route('/retourner', name: 'app_biblio_retourner', methods: ['POST'])]
    public function retourner(Request $request): Response
    {
        $this->csrf($request, 'biblio');
        $site = $this->em->find(Site::class, $request->request->getInt('site'));
        $exemplaire = $this->em->getRepository(Exemplaire::class)->findOneBy(['codeBarre' => trim((string) $request->request->get('code'))]);
        $pret = $exemplaire === null ? null : $this->em->getRepository(Pret::class)->findOneBy(['exemplaire' => $exemplaire, 'dateRetour' => null]);
        if ($site === null || $pret === null) {
            $this->addFlash('error', 'Aucun prêt en cours pour ce code-barres.');
        } else {
            $this->executer(function () use ($pret, $site) {
                $this->prets->retourner($pret, $site);

                return 'Retour enregistré.';
            });
        }

        return $this->redirectToRoute('app_biblio');
    }

    #[Route('/transfert/{id}/receptionner', name: 'app_biblio_receptionner', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function receptionner(Exemplaire $exemplaire, Request $request): Response
    {
        $this->csrf($request, 'biblio');
        $this->executer(function () use ($exemplaire) {
            $this->prets->receptionnerTransfert($exemplaire);

            return 'Transfert réceptionné : le document est à disposition du réservant.';
        });

        return $this->redirectToRoute('app_biblio');
    }

    #[Route('/expirer', name: 'app_biblio_expirer', methods: ['POST'])]
    public function expirer(Request $request): Response
    {
        $this->csrf($request, 'biblio');
        $this->executer(fn () => sprintf('%d réservation(s) expirée(s).', $this->prets->expirerReservations()));

        return $this->redirectToRoute('app_biblio');
    }

    #[Route('/perdu/{id}', name: 'app_biblio_perdu', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function perdu(Pret $pret, Request $request): Response
    {
        $this->csrf($request, 'biblio');
        $this->executer(function () use ($pret) {
            $this->prets->declarerPerdu($pret);

            return 'Exemplaire déclaré perdu, pénalité créée.';
        });

        return $this->redirectToRoute('app_biblio');
    }

    private function csrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /** @param callable(): string $action renvoie le message de succès */
    private function executer(callable $action): void
    {
        try {
            $this->addFlash('success', $action());
        } catch (RegleMetierException $e) {
            $this->addFlash('error', $e->getMessage());
        }
    }
}
