<?php

namespace App\Controller;

use App\Entity\Adherent;
use App\Entity\Edition;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\User;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Service\PretService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADHERENT')]
class AdherentController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly PretService $prets)
    {
    }

    #[Route('/mon-espace', name: 'app_espace')]
    public function espace(): Response
    {
        $adherent = $this->adherentCourant();

        return $this->render('adherent/espace.html.twig', [
            'adherent' => $adherent,
            'enCours' => $this->em->getRepository(Pret::class)->findBy(['adherent' => $adherent, 'dateRetour' => null], ['dateEcheance' => 'ASC']),
            'historique' => $this->em->createQuery('SELECT p FROM ' . Pret::class . ' p WHERE p.adherent = :a AND p.dateRetour IS NOT NULL ORDER BY p.dateRetour DESC')
                ->setParameter('a', $adherent)->setMaxResults(50)->getResult(),
            'reservations' => $this->em->createQuery('SELECT r FROM ' . Reservation::class . ' r WHERE r.adherent = :a AND r.statut IN (:s) ORDER BY r.creeLe ASC')
                ->setParameter('a', $adherent)->setParameter('s', [StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER])->getResult(),
            'penalites' => $this->em->getRepository(Penalite::class)->findBy(['adherent' => $adherent], ['creeLe' => 'DESC']),
            'maintenant' => new \DateTimeImmutable(),
        ]);
    }

    #[Route('/mon-espace/reserver/{id}', name: 'app_reserver', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reserver(Edition $edition, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('reserver' . $edition->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $site = $this->em->find(Site::class, $request->request->getInt('site'));
        if ($site === null) {
            $this->addFlash('error', 'Choisissez un site de retrait.');

            return $this->redirectToRoute('app_edition', ['id' => $edition->getId()]);
        }
        $this->executer(fn () => $this->prets->reserver($this->adherentCourant(), $edition, $site), 'Réservation enregistrée.');

        return $this->redirectToRoute('app_espace');
    }

    #[Route('/mon-espace/prolonger/{id}', name: 'app_prolonger', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function prolonger(Pret $pret, Request $request): Response
    {
        $this->controlerPropriete($pret->getAdherent(), 'prolonger' . $pret->getId(), $request);
        $this->executer(fn () => $this->prets->prolonger($pret), 'Prêt prolongé.');

        return $this->redirectToRoute('app_espace');
    }

    #[Route('/mon-espace/annuler/{id}', name: 'app_annuler_reservation', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function annuler(Reservation $reservation, Request $request): Response
    {
        $this->controlerPropriete($reservation->getAdherent(), 'annuler' . $reservation->getId(), $request);
        $this->executer(function () use ($reservation) {
            $this->prets->annulerReservation($reservation);
        }, 'Réservation annulée.');

        return $this->redirectToRoute('app_espace');
    }

    private function adherentCourant(): Adherent
    {
        /** @var User $user */
        $user = $this->getUser();
        $adherent = $this->em->getRepository(Adherent::class)->findOneBy(['user' => $user]);
        if ($adherent === null) {
            throw $this->createNotFoundException('Aucune fiche adhérent liée à ce compte.');
        }

        return $adherent;
    }

    private function controlerPropriete(Adherent $proprietaire, string $tokenId, Request $request): void
    {
        if ($proprietaire->getId() !== $this->adherentCourant()->getId()) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function executer(callable $action, string $succes): void
    {
        try {
            $action();
            $this->em->flush();
            $this->addFlash('success', $succes);
        } catch (RegleMetierException $e) {
            $this->addFlash('error', $e->getMessage());
        }
    }
}
