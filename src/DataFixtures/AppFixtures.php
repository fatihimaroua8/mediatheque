<?php

namespace App\DataFixtures;

use App\Entity\Adherent;
use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Formule;
use App\Entity\Oeuvre;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\User;
use App\Enum\StatutExemplaire;
use App\Enum\TypeDocument;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $om): void
    {
        mt_srand(42);
        $now = new \DateTimeImmutable('now');

        // --- Sites ---
        $sites = [];
        foreach ([['Médiathèque Centre-ville', 'Agadir'], ['Médiathèque Anza', 'Agadir']] as [$nom, $ville]) {
            $s = (new Site())->setNom($nom)->setVille($ville);
            $om->persist($s);
            $sites[] = $s;
        }

        // --- Formules ---
        $formules = [];
        foreach ([['Découverte', 3, 21, 1, '60.00'], ['Standard', 5, 28, 2, '120.00'], ['Premium', 10, 35, 3, '200.00']] as [$nom, $max, $duree, $prol, $tarif]) {
            $f = (new Formule())->setNom($nom)->setMaxPrets($max)->setDureePretJours($duree)->setMaxProlongations($prol)->setTarifAnnuel($tarif);
            $om->persist($f);
            $formules[] = $f;
        }

        // --- Comptes ---
        $mkUser = function (string $email, array $roles) use ($om): User {
            $u = new User();
            $u->setEmail($email);
            $u->setRoles($roles);
            $u->setPassword($this->hasher->hashPassword($u, 'password'));
            $om->persist($u);
            return $u;
        };
        $mkUser('admin@mediatheque.test', ['ROLE_ADMIN']);
        $mkUser('biblio@mediatheque.test', ['ROLE_BIBLIOTHECAIRE']);

        // --- Catalogue : titre, contributeurs (séparés par /), type, éditeur, année ---
        $catalogue = [
            ["L'Étranger", 'Albert Camus', 'L', 'Gallimard', 1942],
            ['Le Petit Prince', 'Antoine de Saint-Exupéry', 'L', 'Gallimard', 1943],
            ['Les Misérables', 'Victor Hugo', 'L', 'Hachette', 1862],
            ['Germinal', 'Émile Zola', 'L', 'Fasquelle', 1885],
            ['Madame Bovary', 'Gustave Flaubert', 'L', 'Michel Lévy', 1857],
            ['Le Pain nu', 'Mohamed Choukri', 'L', 'Maspero', 1980],
            ['La Boîte à merveilles', 'Ahmed Sefrioui', 'L', 'Seuil', 1954],
            ['Le Passé simple', 'Driss Chraïbi', 'L', 'Denoël', 1954],
            ["L'Enfant de sable", 'Tahar Ben Jelloun', 'L', 'Seuil', 1985],
            ['La Nuit sacrée', 'Tahar Ben Jelloun', 'L', 'Seuil', 1987],
            ['Bel-Ami', 'Guy de Maupassant', 'L', 'Ollendorff', 1885],
            ['Le Rouge et le Noir', 'Stendhal', 'L', 'Levavasseur', 1830],
            ['Candide', 'Voltaire', 'L', 'Cramer', 1759],
            ['Notre-Dame de Paris', 'Victor Hugo', 'L', 'Gosselin', 1831],
            ['Le Comte de Monte-Cristo', 'Alexandre Dumas', 'L', 'Pétion', 1846],
            ['Les Trois Mousquetaires', 'Alexandre Dumas', 'L', 'Baudry', 1844],
            ['1984', 'George Orwell', 'L', 'Gallimard', 1950],
            ['Le Meilleur des mondes', 'Aldous Huxley', 'L', 'Plon', 1932],
            ["L'Alchimiste", 'Paulo Coelho', 'L', 'Anne Carrière', 1994],
            ['Sapiens', 'Yuval Noah Harari', 'L', 'Albin Michel', 2015],
            ["Harry Potter à l'école des sorciers", 'J.K. Rowling', 'L', 'Gallimard Jeunesse', 1998],
            ['Dune', 'Frank Herbert', 'L', 'Robert Laffont', 1970],
            ['Les Fleurs du mal', 'Charles Baudelaire', 'L', 'Poulet-Malassis', 1857],
            ['Voyage au bout de la nuit', 'Louis-Ferdinand Céline', 'L', 'Denoël', 1932],
            ['Notre-Dame des fleurs', 'Jean Genet', 'L', 'Gallimard', 1948],
            ['Tintin au Tibet', 'Hergé', 'B', 'Casterman', 1960],
            ["Astérix le Gaulois", 'René Goscinny/Albert Uderzo', 'B', 'Dargaud', 1961],
            ['Persepolis', 'Marjane Satrapi', 'B', "L'Association", 2000],
            ["Le Secret de l'Espadon", 'Edgar P. Jacobs', 'B', 'Dupuis', 1950],
            ['La Ballade des Dalton', 'Morris/René Goscinny', 'B', 'Dupuis', 1960],
            ['Maus', 'Art Spiegelman', 'B', 'Flammarion', 1987],
            ["L'Arabe du futur", 'Riad Sattouf', 'B', 'Allary', 2014],
            ['On a marché sur la Lune', 'Hergé', 'B', 'Casterman', 1954],
            ['Gaston Lagaffe', 'André Franquin', 'B', 'Dupuis', 1960],
            ['Blacksad', 'Juan Díaz Canales/Juanjo Guarnido', 'B', 'Dargaud', 2000],
            ["Le Fabuleux Destin d'Amélie Poulain", 'Jean-Pierre Jeunet', 'D', 'UGC', 2001],
            ['Intouchables', 'Olivier Nakache/Éric Toledano', 'D', 'Gaumont', 2011],
            ['Le Roi Lion', 'Roger Allers/Rob Minkoff', 'D', 'Disney', 1994],
            ['Titanic', 'James Cameron', 'D', 'Paramount', 1997],
            ['Inception', 'Christopher Nolan', 'D', 'Warner Bros.', 2010],
            ['La Haine', 'Mathieu Kassovitz', 'D', 'Studio Canal', 1995],
            ['Le Grand Bleu', 'Luc Besson', 'D', 'Gaumont', 1988],
            ['Casablanca', 'Michael Curtiz', 'D', 'Warner Bros.', 1942],
            ['Cinema Paradiso', 'Giuseppe Tornatore', 'D', 'Cristaldi Film', 1988],
        ];
        $types = ['L' => TypeDocument::LIVRE, 'B' => TypeDocument::BD, 'D' => TypeDocument::DVD];

        $editions = [];
        $copies = [];
        $n = 0;
        foreach ($catalogue as $i => [$titre, $auteurs, $code, $editeur, $annee]) {
            $type = $types[$code];
            $role = $type === TypeDocument::DVD ? 'réalisateur' : 'auteur';
            $oeuvre = (new Oeuvre())
                ->setTitre($titre)
                ->setContributeurs(array_map(fn ($nom) => ['nom' => trim($nom), 'role' => $role], explode('/', $auteurs)));
            $om->persist($oeuvre);

            $edition = (new Edition())
                ->setOeuvre($oeuvre)
                ->setType($type)
                ->setEditeur($editeur)
                ->setAnneePublication($annee)
                ->setIsbn($type === TypeDocument::DVD ? null : sprintf('978%010d', 2000000000 + $i * 37));
            $om->persist($edition);
            $editions[$i] = $edition;

            for ($c = 0; $c < 4; $c++) {
                $site = $sites[($i + $c) % 2];
                $ex = (new Exemplaire())
                    ->setEdition($edition)
                    ->setSiteOrigine($site)
                    ->setSiteActuel($site)
                    ->setCodeBarre(sprintf('MED-%04d', ++$n));
                $om->persist($ex);
                $copies[$i][$c] = $ex;
            }
        }

        // --- Adhérents (30) ---
        $prenoms = ['Fatima', 'Youssef', 'Imane', 'Omar', 'Salma', 'Hamza', 'Khadija', 'Anas', 'Meryem', 'Reda'];
        $noms = ['Benali', 'El Amrani', 'Idrissi'];
        $adherents = [];
        $k = 0;
        foreach ($noms as $nom) {
            foreach ($prenoms as $prenom) {
                $a = (new Adherent())
                    ->setNom($nom)
                    ->setPrenom($prenom)
                    ->setFormule($formules[$k % 3])
                    ->setFinAbonnement($k >= 28 ? $now->modify('-2 months') : $now->modify('+' . (2 + $k % 10) . ' months'));
                if ($k < 3) {
                    $a->setUser($mkUser('adherent' . ($k + 1) . '@mediatheque.test', ['ROLE_ADHERENT']));
                }
                $om->persist($a);
                $adherents[$k] = $a;
                $k++;
            }
        }

        // --- Prêts ---
        $preter = function (Adherent $a, Exemplaire $e, \DateTimeImmutable $debut, ?\DateTimeImmutable $retour = null) use ($om): Pret {
            $duree = $a->getFormule()->getDureePretJours();
            $p = (new Pret())
                ->setAdherent($a)
                ->setExemplaire($e)
                ->setDateDebut($debut)
                ->setDateEcheance($debut->modify("+{$duree} days"));
            if ($retour) {
                $p->setDateRetour($retour);
            } else {
                $e->setStatut(StatutExemplaire::PRETE);
            }
            $om->persist($p);
            return $p;
        };

        // Prêts passés, rendus (certains en retard, avec pénalité réglée)
        for ($j = 0; $j < 25; $j++) {
            $a = $adherents[$j % 30];
            $e = $copies[30 + ($j % 10)][3];
            $debut = $now->modify('-' . (170 - 6 * $j) . ' days');
            $duree = $a->getFormule()->getDureePretJours();
            $retour = $debut->modify('+' . mt_rand(7, $duree + 8) . ' days');
            $p = $preter($a, $e, $debut, $retour);
            if ($retour > $p->getDateEcheance()) {
                $jours = $retour->diff($p->getDateEcheance())->days;
                $om->persist((new Penalite())
                    ->setAdherent($a)
                    ->setPret($p)
                    ->setMotif('RETARD')
                    ->setMontant(number_format($jours * 0.20, 2, '.', ''))
                    ->setCreeLe($retour)
                    ->setReglee(true));
            }
        }

        // Adhérent 0 (formule Découverte, 3 prêts max) : limite atteinte
        foreach ([10, 11, 12] as $ei) {
            $preter($adherents[0], $copies[$ei][0], $now->modify('-5 days'));
        }
        // Édition 5 (Le Pain nu) : tous les exemplaires sont prêtés
        foreach ([6, 7, 8, 9] as $c => $ai) {
            $preter($adherents[$ai], $copies[5][$c], $now->modify('-' . (3 + $c) . ' days'));
        }
        // 3 prêts en retard
        foreach ([3, 4, 5] as $j => $ai) {
            $d = $adherents[$ai]->getFormule()->getDureePretJours();
            $preter($adherents[$ai], $copies[20 + $j][0], $now->modify('-' . ($d + 4 + $j) . ' days'));
        }
        // 8 prêts en cours normaux
        foreach (range(10, 17) as $j => $ai) {
            $preter($adherents[$ai], $copies[23 + $j][0], $now->modify('-' . (2 + $j) . ' days'));
        }

        // --- Réservations en attente sur l'édition 5 ---
        foreach ([[20, 3], [21, 1]] as [$ai, $jours]) {
            $om->persist((new Reservation())
                ->setEdition($editions[5])
                ->setAdherent($adherents[$ai])
                ->setSiteRetrait($sites[0])
                ->setCreeLe($now->modify("-{$jours} days")));
        }

        $om->flush();
    }
}