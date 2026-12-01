<?php

namespace App\Service;

use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Enum\StatutReservation;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Indicateurs du tableau de bord (niveau 3).
 * Le taux de rotation = prêts sur la période / nombre d'exemplaires (par type de document).
 */
class StatistiquesService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, int|string> */
    public function indicateurs(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        return [
            'exemplaires' => (int) $this->scalaire('SELECT COUNT(x.id) FROM ' . Exemplaire::class . ' x'),
            'pretsEnCours' => (int) $this->scalaire('SELECT COUNT(p.id) FROM ' . Pret::class . ' p WHERE p.dateRetour IS NULL'),
            'pretsEnRetard' => (int) $this->scalaire(
                'SELECT COUNT(p.id) FROM ' . Pret::class . ' p WHERE p.dateRetour IS NULL AND p.dateEcheance < :now',
                ['now' => [$now, Types::DATETIME_IMMUTABLE]]
            ),
            'reservationsActives' => (int) $this->scalaire(
                'SELECT COUNT(r.id) FROM ' . Reservation::class . ' r WHERE r.statut IN (:s)',
                ['s' => [[StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER], null]]
            ),
            'penalitesDues' => number_format((float) ($this->scalaire('SELECT SUM(pe.montant) FROM ' . Penalite::class . ' pe WHERE pe.reglee = false') ?? 0), 2, ',', ' '),
        ];
    }

    /**
     * @return list<array{type: string, prets: int, exemplaires: int, taux: float}>
     */
    public function tauxRotation(int $mois = 12, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $depuis = $now->modify("-{$mois} months");

        $prets = $this->parType(
            'SELECT e.type AS t, COUNT(p.id) AS n FROM ' . Pret::class . ' p JOIN p.exemplaire x JOIN x.edition e
             WHERE p.dateDebut >= :depuis GROUP BY e.type',
            ['depuis' => [$depuis, Types::DATETIME_IMMUTABLE]]
        );
        $exemplaires = $this->parType('SELECT e.type AS t, COUNT(x.id) AS n FROM ' . Exemplaire::class . ' x JOIN x.edition e GROUP BY e.type');

        $out = [];
        foreach ($exemplaires as $type => $nbEx) {
            $nbPrets = $prets[$type] ?? 0;
            $out[] = ['type' => $type, 'prets' => $nbPrets, 'exemplaires' => $nbEx, 'taux' => $nbEx > 0 ? round($nbPrets / $nbEx, 2) : 0.0];
        }

        return $out;
    }

    /** @return list<array{titre: string, nb: int}> */
    public function plusEmpruntes(int $limite = 10): array
    {
        $rows = $this->em->createQuery(
            'SELECT o.titre AS titre, COUNT(p.id) AS nb FROM ' . Pret::class . ' p
             JOIN p.exemplaire x JOIN x.edition e JOIN e.oeuvre o
             GROUP BY o.id, o.titre ORDER BY nb DESC, o.titre ASC'
        )->setMaxResults($limite)->getArrayResult();

        return array_map(fn (array $r) => ['titre' => $r['titre'], 'nb' => (int) $r['nb']], $rows);
    }

    /**
     * Éditions possédant au moins un exemplaire mais jamais empruntées.
     *
     * @return Edition[]
     */
    public function jamaisEmpruntes(int $limite = 100): array
    {
        return $this->em->createQuery(
            'SELECT e, o FROM ' . Edition::class . ' e JOIN e.oeuvre o
             WHERE EXISTS (SELECT 1 FROM ' . Exemplaire::class . ' x1 WHERE x1.edition = e)
               AND NOT EXISTS (SELECT 1 FROM ' . Pret::class . ' p JOIN p.exemplaire x2 WHERE x2.edition = e)
             ORDER BY o.titre ASC'
        )->setMaxResults($limite)->getResult();
    }

    /** @param array<string, array{0: mixed, 1: ?string}> $params */
    private function scalaire(string $dql, array $params = []): mixed
    {
        $q = $this->em->createQuery($dql);
        foreach ($params as $nom => [$valeur, $type]) {
            $q->setParameter($nom, $valeur, $type);
        }

        return $q->getSingleScalarResult();
    }

    /** @return array<string, int> */
    private function parType(string $dql, array $params = []): array
    {
        $q = $this->em->createQuery($dql);
        foreach ($params as $nom => [$valeur, $type]) {
            $q->setParameter($nom, $valeur, $type);
        }
        $out = [];
        foreach ($q->getArrayResult() as $r) {
            $t = $r['t'] instanceof \BackedEnum ? $r['t']->value : (string) $r['t'];
            $out[$t] = (int) $r['n'];
        }

        return $out;
    }
}
