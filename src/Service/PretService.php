<?php

namespace App\Service;

use App\Entity\Adherent;
use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Enum\TypeDocument;
use App\Exception\RegleMetierException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Règles métier des prêts, retours, prolongations et réservations.
 * Chaque opération est transactionnelle et verrouille l'exemplaire concerné.
 */
class PretService
{
    public const PENALITE_RETARD_PAR_JOUR = 0.20;
    public const MONTANT_DEGRADATION = '10.00';
    public const DELAI_RETRAIT_JOURS = 3;
    public const DELAI_TRANSFERT_JOURS = 2;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function emprunter(Adherent $adherent, Exemplaire $exemplaire, ?\DateTimeImmutable $now = null): Pret
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($adherent, $exemplaire, $now): Pret {
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            $this->verifierAdherent($adherent, $now);

            $enCours = $this->pretsEnCours($adherent);
            if (count($enCours) >= $adherent->getFormule()->getMaxPrets()) {
                throw new RegleMetierException(sprintf('Limite de %d prêts simultanés atteinte.', $adherent->getFormule()->getMaxPrets()));
            }
            foreach ($enCours as $p) {
                if ($p->getDateEcheance() < $now) {
                    throw new RegleMetierException("Un prêt est en retard : retournez-le avant d'emprunter.");
                }
            }

            $reservation = null;
            $statut = $exemplaire->getStatut();
            if ($statut === StatutExemplaire::A_RETIRER) {
                $reservation = $this->em->getRepository(Reservation::class)
                    ->findOneBy(['exemplaire' => $exemplaire, 'statut' => StatutReservation::A_RETIRER]);
                if ($reservation === null || $reservation->getAdherent()->getId() !== $adherent->getId()) {
                    throw new RegleMetierException('Cet exemplaire est mis de côté pour un autre adhérent.');
                }
            } elseif ($statut !== StatutExemplaire::DISPONIBLE) {
                throw new RegleMetierException(sprintf('Exemplaire non disponible (%s).', $statut->value));
            }

            $pret = (new Pret())
                ->setAdherent($adherent)
                ->setExemplaire($exemplaire)
                ->setDateDebut($now)
                ->setDateEcheance($now->modify('+' . $adherent->getFormule()->getDureePretJours() . ' days'));
            $exemplaire->setStatut(StatutExemplaire::PRETE);
            $reservation?->setStatut(StatutReservation::HONOREE);
            $this->em->persist($pret);

            return $pret;
        });
    }

    public function prolonger(Pret $pret, ?\DateTimeImmutable $now = null): Pret
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($pret, $now): Pret {
            if ($pret->getDateRetour() !== null) {
                throw new RegleMetierException('Ce prêt est déjà clôturé.');
            }
            $adherent = $pret->getAdherent();
            $this->verifierAdherent($adherent, $now);

            if ($pret->getNbProlongations() >= $adherent->getFormule()->getMaxProlongations()) {
                throw new RegleMetierException('Nombre maximal de prolongations atteint.');
            }
            if ($pret->getDateEcheance() < $now) {
                throw new RegleMetierException('Un prêt en retard ne peut pas être prolongé.');
            }
            $attente = $this->em->getRepository(Reservation::class)->count([
                'edition' => $pret->getExemplaire()->getEdition(),
                'statut' => StatutReservation::EN_ATTENTE,
            ]);
            if ($attente > 0) {
                throw new RegleMetierException('Prolongation impossible : ce document est attendu par un autre adhérent.');
            }

            $pret->setDateEcheance($pret->getDateEcheance()->modify('+' . $adherent->getFormule()->getDureePretJours() . ' days'));
            $pret->setNbProlongations($pret->getNbProlongations() + 1);

            return $pret;
        });
    }

    public function retourner(Pret $pret, Site $siteRetour, ?\DateTimeImmutable $now = null): Pret
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($pret, $siteRetour, $now): Pret {
            if ($pret->getDateRetour() !== null) {
                throw new RegleMetierException('Ce prêt est déjà clôturé.');
            }
            $exemplaire = $pret->getExemplaire();
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);

            $pret->setDateRetour($now);
            $exemplaire->setSiteActuel($siteRetour);

            if ($now > $pret->getDateEcheance()) {
                $jours = (int) ceil(($now->getTimestamp() - $pret->getDateEcheance()->getTimestamp()) / 86400);
                $this->em->persist((new Penalite())
                    ->setAdherent($pret->getAdherent())
                    ->setPret($pret)
                    ->setMotif('RETARD')
                    ->setMontant(number_format($jours * self::PENALITE_RETARD_PAR_JOUR, 2, '.', ''))
                    ->setCreeLe($now)
                    ->setReglee(false));

                $fin = $now->setTime(0, 0)->modify("+{$jours} days");
                $adherent = $pret->getAdherent();
                if ($adherent->getBloqueJusquau() === null || $adherent->getBloqueJusquau() < $fin) {
                    $adherent->setBloqueJusquau($fin);
                }
            }

            $this->remettreEnCirculation($exemplaire, $now);

            return $pret;
        });
    }

    public function reserver(Adherent $adherent, Edition $edition, Site $siteRetrait, ?\DateTimeImmutable $now = null): Reservation
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($adherent, $edition, $siteRetrait, $now): Reservation {
            $this->verifierAdherent($adherent, $now);

            foreach ([StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER] as $statut) {
                $existante = $this->em->getRepository(Reservation::class)
                    ->findOneBy(['adherent' => $adherent, 'edition' => $edition, 'statut' => $statut]);
                if ($existante !== null) {
                    throw new RegleMetierException('Vous avez déjà une réservation active pour ce document.');
                }
            }
            foreach ($this->pretsEnCours($adherent) as $p) {
                if ($p->getExemplaire()->getEdition()->getId() === $edition->getId()) {
                    throw new RegleMetierException('Vous empruntez déjà ce document.');
                }
            }

            $disponibles = $this->em->getRepository(Exemplaire::class)
                ->findBy(['edition' => $edition, 'statut' => StatutExemplaire::DISPONIBLE]);
            foreach ($disponibles as $ex) {
                if ($ex->getSiteActuel()->getId() === $siteRetrait->getId()) {
                    throw new RegleMetierException('Un exemplaire est disponible sur ce site : empruntez-le directement.');
                }
            }

            $reservation = (new Reservation())
                ->setEdition($edition)
                ->setAdherent($adherent)
                ->setSiteRetrait($siteRetrait)
                ->setCreeLe($now);
            $this->em->persist($reservation);

            // Disponible uniquement sur l'autre site : transfert immédiat
            if ($disponibles !== []) {
                $ex = $disponibles[0];
                $this->em->refresh($ex, LockMode::PESSIMISTIC_WRITE);
                if ($ex->getStatut() === StatutExemplaire::DISPONIBLE) {
                    $this->attribuer($reservation, $ex, $now);
                }
            }

            return $reservation;
        });
    }

    public function receptionnerTransfert(Exemplaire $exemplaire, ?\DateTimeImmutable $now = null): Exemplaire
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($exemplaire, $now): Exemplaire {
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            if ($exemplaire->getStatut() !== StatutExemplaire::EN_TRANSIT) {
                throw new RegleMetierException("Cet exemplaire n'est pas en transit.");
            }
            $reservation = $this->em->getRepository(Reservation::class)
                ->findOneBy(['exemplaire' => $exemplaire, 'statut' => StatutReservation::A_RETIRER]);
            if ($reservation === null) {
                $exemplaire->setStatut(StatutExemplaire::DISPONIBLE);

                return $exemplaire;
            }
            $exemplaire->setSiteActuel($reservation->getSiteRetrait());
            $exemplaire->setStatut(StatutExemplaire::A_RETIRER);
            $reservation->setDateLimiteRetrait($now->modify('+' . self::DELAI_RETRAIT_JOURS . ' days'));

            return $exemplaire;
        });
    }

    public function declarerPerdu(Pret $pret, ?\DateTimeImmutable $now = null): Pret
    {
        $montant = match ($pret->getExemplaire()->getEdition()->getType()) {
            TypeDocument::LIVRE => '25.00',
            TypeDocument::BD => '20.00',
            TypeDocument::DVD => '30.00',
        };

        return $this->cloturer($pret, $now ?? new \DateTimeImmutable(), StatutExemplaire::PERDU, 'PERTE', $montant);
    }

    public function declarerAbime(Pret $pret, ?\DateTimeImmutable $now = null): Pret
    {
        return $this->cloturer($pret, $now ?? new \DateTimeImmutable(), StatutExemplaire::ABIME, 'DEGRADATION', self::MONTANT_DEGRADATION);
    }

    /** Libère les réservations non retirées à temps et sert la personne suivante. */
    /**
     * Annule une réservation active. Si un exemplaire était déjà mis de côté pour elle,
     * il est proposé au suivant de la file ou redevient disponible.
     */
    public function annulerReservation(Reservation $reservation, ?\DateTimeImmutable $now = null): Reservation
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($reservation, $now): Reservation {
            $statut = $reservation->getStatut();
            if (!in_array($statut, [StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER], true)) {
                throw new RegleMetierException('Cette réservation n\'est plus active.');
            }
            $reservation->setStatut(StatutReservation::ANNULEE);

            $exemplaire = $reservation->getExemplaire();
            if ($statut === StatutReservation::A_RETIRER && $exemplaire !== null) {
                $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
                if (in_array($exemplaire->getStatut(), [StatutExemplaire::A_RETIRER, StatutExemplaire::EN_TRANSIT], true)) {
                    $this->remettreEnCirculation($exemplaire, $now);
                }
            }

            return $reservation;
        });
    }

    public function expirerReservations(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();

        return $this->transactionnel(function () use ($now): int {
            $expirees = $this->em->createQuery(
                'SELECT r FROM App\Entity\Reservation r WHERE r.statut = :statut AND r.dateLimiteRetrait < :now'
            )
                ->setParameter('statut', StatutReservation::A_RETIRER)
                ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
                ->getResult();

            foreach ($expirees as $reservation) {
                $reservation->setStatut(StatutReservation::EXPIREE);
                $exemplaire = $reservation->getExemplaire();
                if ($exemplaire !== null) {
                    $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
                    if (in_array($exemplaire->getStatut(), [StatutExemplaire::A_RETIRER, StatutExemplaire::EN_TRANSIT], true)) {
                        $this->remettreEnCirculation($exemplaire, $now);
                    }
                }
            }

            return count($expirees);
        });
    }

    private function cloturer(Pret $pret, \DateTimeImmutable $now, StatutExemplaire $statut, string $motif, string $montant): Pret
    {
        return $this->transactionnel(function () use ($pret, $now, $statut, $motif, $montant): Pret {
            if ($pret->getDateRetour() !== null) {
                throw new RegleMetierException('Ce prêt est déjà clôturé.');
            }
            $exemplaire = $pret->getExemplaire();
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);

            $pret->setDateRetour($now);
            $exemplaire->setStatut($statut);
            $this->em->persist((new Penalite())
                ->setAdherent($pret->getAdherent())
                ->setPret($pret)
                ->setMotif($motif)
                ->setMontant($montant)
                ->setCreeLe($now)
                ->setReglee(false));

            return $pret;
        });
    }

    private function remettreEnCirculation(Exemplaire $exemplaire, \DateTimeImmutable $now): void
    {
        $suivante = $this->em->getRepository(Reservation::class)->findOneBy(
            ['edition' => $exemplaire->getEdition(), 'statut' => StatutReservation::EN_ATTENTE],
            ['creeLe' => 'ASC', 'id' => 'ASC']
        );
        if ($suivante === null) {
            $exemplaire->setStatut(StatutExemplaire::DISPONIBLE);

            return;
        }
        $this->attribuer($suivante, $exemplaire, $now);
    }

    private function attribuer(Reservation $reservation, Exemplaire $exemplaire, \DateTimeImmutable $now): void
    {
        $reservation->setExemplaire($exemplaire);
        $reservation->setStatut(StatutReservation::A_RETIRER);

        if ($exemplaire->getSiteActuel()->getId() === $reservation->getSiteRetrait()->getId()) {
            $exemplaire->setStatut(StatutExemplaire::A_RETIRER);
            $delai = self::DELAI_RETRAIT_JOURS;
        } else {
            $exemplaire->setStatut(StatutExemplaire::EN_TRANSIT);
            $delai = self::DELAI_RETRAIT_JOURS + self::DELAI_TRANSFERT_JOURS;
        }
        $reservation->setDateLimiteRetrait($now->modify("+{$delai} days"));
    }

    private function verifierAdherent(Adherent $adherent, \DateTimeImmutable $now): void
    {
        $aujourdhui = $now->setTime(0, 0);
        if ($adherent->getFinAbonnement() === null || $adherent->getFinAbonnement() < $aujourdhui) {
            throw new RegleMetierException('Abonnement expiré.');
        }
        if ($adherent->getBloqueJusquau() !== null && $adherent->getBloqueJusquau() >= $aujourdhui) {
            throw new RegleMetierException(sprintf("Adhérent bloqué jusqu'au %s.", $adherent->getBloqueJusquau()->format('d/m/Y')));
        }
    }

    /** @return Pret[] */
    private function pretsEnCours(Adherent $adherent): array
    {
        return $this->em->getRepository(Pret::class)->findBy(['adherent' => $adherent, 'dateRetour' => null]);
    }

    private function transactionnel(callable $operation): mixed
    {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();
        try {
            $resultat = $operation();
            $this->em->flush();
            $connexion->commit();

            return $resultat;
        } catch (\Throwable $e) {
            $connexion->rollBack();
            throw $e;
        }
    }
}