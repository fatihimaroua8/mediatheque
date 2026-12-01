<?php

namespace App\Service;

use App\Entity\Edition;
use App\Entity\Oeuvre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Création de fiches catalogue à partir d'un ISBN (Open Library).
 * Règle : les données du catalogue priment ; un import ne remplit que les champs vides.
 */
class ImportCatalogueService
{
    public const MAX_LOT = 30;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OpenLibraryClient $client,
    ) {
    }

    /** Normalise un ISBN-10 ou ISBN-13 (tirets et espaces ignorés) en ISBN-13, ou null s'il est invalide. */
    public static function normaliserIsbn(string $brut): ?string
    {
        $s = strtoupper((string) preg_replace('/[\s-]+/', '', $brut));

        if (preg_match('/^\d{13}$/', $s)) {
            return self::cle13(substr($s, 0, 12)) === (int) $s[12] ? $s : null;
        }
        if (preg_match('/^\d{9}[\dX]$/', $s)) {
            $somme = 0;
            for ($i = 0; $i < 10; ++$i) {
                $somme += ($s[$i] === 'X' ? 10 : (int) $s[$i]) * (10 - $i);
            }
            if ($somme % 11 !== 0) {
                return null;
            }
            $base = '978' . substr($s, 0, 9);

            return $base . self::cle13($base);
        }

        return null;
    }

    public function importer(string $brut): ResultatImport
    {
        $isbn = self::normaliserIsbn($brut);
        if ($isbn === null) {
            return new ResultatImport(trim($brut), 'echec', 'ISBN invalide (10 ou 13 chiffres, clé de contrôle incorrecte).');
        }

        $edition = $this->em->getRepository(Edition::class)->findOneBy(['isbn' => $isbn]);

        $notice = null;
        $reseauKo = false;
        try {
            $notice = $this->client->chercher($isbn);
        } catch (ExceptionInterface) {
            $reseauKo = true;
        }

        if ($edition !== null) {
            return $this->completer($edition, $isbn, $notice);
        }
        if ($reseauKo) {
            return new ResultatImport($isbn, 'echec', 'Open Library est injoignable : réessayez plus tard.');
        }
        if ($notice === null) {
            return new ResultatImport($isbn, 'echec', 'Aucune notice trouvée pour cet ISBN.');
        }

        // Une même œuvre peut avoir plusieurs éditions : on réutilise l'œuvre de même titre.
        $oeuvre = $this->em->getRepository(Oeuvre::class)->findOneBy(['titre' => $notice['titre']]);
        if ($oeuvre === null) {
            $oeuvre = (new Oeuvre())
                ->setTitre($notice['titre'])
                ->setContributeurs(array_map(fn (string $nom) => ['nom' => $nom, 'role' => 'auteur'], $notice['auteurs']));
            $this->em->persist($oeuvre);
        }

        $edition = (new Edition())
            ->setOeuvre($oeuvre)
            ->setIsbn($isbn)
            ->setEditeur($notice['editeur'])
            ->setAnneePublication($notice['annee'])
            ->setCouvertureUrl($notice['couverture']);
        $this->em->persist($edition);
        $this->em->flush();

        $manques = [];
        foreach (['auteurs' => 'auteur', 'editeur' => 'éditeur', 'annee' => 'année', 'couverture' => 'couverture'] as $cle => $libelle) {
            if ($notice[$cle] === null || $notice[$cle] === []) {
                $manques[] = $libelle;
            }
        }
        $message = 'Fiche créée' . ($manques !== [] ? ' (à compléter : ' . implode(', ', $manques) . ')' : '') . '. Ajoutez les exemplaires dans le back-office.';

        return new ResultatImport($isbn, 'cree', $message, $notice['titre']);
    }

    /**
     * Import d'un lot : chaque ISBN est traité séparément, une erreur ne bloque pas les autres.
     *
     * @return list<ResultatImport>
     */
    public function importerLot(string $texte): array
    {
        $bruts = preg_split('/[\s,;]+/', trim($texte), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $vus = [];
        $resultats = [];
        foreach ($bruts as $brut) {
            $cle = self::normaliserIsbn($brut) ?? $brut;
            if (isset($vus[$cle])) {
                continue;
            }
            $vus[$cle] = true;
            if (count($vus) > self::MAX_LOT) {
                $resultats[] = new ResultatImport($brut, 'echec', sprintf('Lot limité à %d ISBN : relancez avec le reste.', self::MAX_LOT));
                break;
            }
            $resultats[] = $this->importer($brut);
        }

        return $resultats;
    }

    private function completer(Edition $edition, string $isbn, ?array $notice): ResultatImport
    {
        $titre = $edition->getOeuvre()?->getTitre();
        $remplis = [];
        if ($notice !== null) {
            if (($edition->getEditeur() === null || $edition->getEditeur() === '') && $notice['editeur'] !== null) {
                $edition->setEditeur($notice['editeur']);
                $remplis[] = 'éditeur';
            }
            if ($edition->getAnneePublication() === null && $notice['annee'] !== null) {
                $edition->setAnneePublication($notice['annee']);
                $remplis[] = 'année';
            }
            if (($edition->getCouvertureUrl() === null || $edition->getCouvertureUrl() === '') && $notice['couverture'] !== null) {
                $edition->setCouvertureUrl($notice['couverture']);
                $remplis[] = 'couverture';
            }
        }
        if ($remplis === []) {
            return new ResultatImport($isbn, 'ignore', 'Déjà au catalogue : rien à compléter.', $titre);
        }
        $this->em->flush();

        return new ResultatImport($isbn, 'complete', 'Déjà au catalogue : champs vides complétés (' . implode(', ', $remplis) . ').', $titre);
    }

    private static function cle13(string $douze): int
    {
        $somme = 0;
        for ($i = 0; $i < 12; ++$i) {
            $somme += (int) $douze[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $somme % 10) % 10;
    }
}
