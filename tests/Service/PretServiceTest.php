<?php

namespace App\Tests\Service;

use App\Entity\Adherent;
use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Formule;
use App\Entity\Oeuvre;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Service\PretService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class PretServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private PretService $service;
    private \DateTimeImmutable $now;
    private Site $siteA;
    private Site $siteB;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get('doctrine')->getManager();
        $this->em->getConnection()->beginTransaction();
        $this->service = new PretService($this->em);
        $this->now = new \DateTimeImmutable('2026-06-15 10:00:00');
        $this->siteA = $this->creerSite('Site A');
        $this->siteB = $this->creerSite('Site B');
    }

    protected function tearDown(): void
    {
        $connexion = $this->em->getConnection();
        while ($connexion->isTransactionActive()) {
            $connexion->rollBack();
        }
        parent::tearDown();
    }

    // ---------- Prêts ----------

    public function testEmprunterCreeUnPretEtMarqueLExemplaire(): void
    {
        $adherent = $this->creerAdherent();
        $exemplaire = $this->creerExemplaire($this->creerEdition());

        $pret = $this->service->emprunter($adherent, $exemplaire, $this->now);

        $this->assertSame(StatutExemplaire::PRETE, $exemplaire->getStatut());
        $this->assertEquals($this->now->modify('+21 days'), $pret->getDateEcheance());
        $this->assertNull($pret->getDateRetour());
    }

    public function testRefusSiLimiteDePretsAtteinte(): void
    {
        $adherent = $this->creerAdherent($this->creerFormule(1));
        $edition = $this->creerEdition();
        $this->service->emprunter($adherent, $this->creerExemplaire($edition), $this->now);

        $this->expectException(RegleMetierException::class);
        $this->service->emprunter($adherent, $this->creerExemplaire($edition), $this->now);
    }

    public function testRefusSiExemplaireDejaPrete(): void
    {
        $exemplaire = $this->creerExemplaire($this->creerEdition());
        $this->service->emprunter($this->creerAdherent(), $exemplaire, $this->now);

        $this->expectException(RegleMetierException::class);
        $this->service->emprunter($this->creerAdherent(), $exemplaire, $this->now);
    }

    public function testRefusSiAbonnementExpire(): void
    {
        $adherent = $this->creerAdherent(null, '2026-01-01');

        $this->expectException(RegleMetierException::class);
        $this->service->emprunter($adherent, $this->creerExemplaire($this->creerEdition()), $this->now);
    }

    public function testRefusSiUnPretEstEnRetard(): void
    {
        $adherent = $this->creerAdherent();
        $edition = $this->creerEdition();
        $this->service->emprunter($adherent, $this->creerExemplaire($edition), new \DateTimeImmutable('2026-05-01 10:00:00'));

        $this->expectException(RegleMetierException::class);
        $this->service->emprunter($adherent, $this->creerExemplaire($edition), $this->now);
    }

    // ---------- Prolongations ----------

    public function testProlongationAccordeeQuandPersonneNAttend(): void
    {
        $pret = $this->service->emprunter($this->creerAdherent(), $this->creerExemplaire($this->creerEdition()), $this->now);
        $echeance = $pret->getDateEcheance();

        $this->service->prolonger($pret, $this->now->modify('+1 day'));

        $this->assertEquals($echeance->modify('+21 days'), $pret->getDateEcheance());
        $this->assertSame(1, $pret->getNbProlongations());
    }

    public function testProlongationRefuseeSiQuelquUnAttend(): void
    {
        $edition = $this->creerEdition();
        $pret = $this->service->emprunter($this->creerAdherent(), $this->creerExemplaire($edition), $this->now);
        $this->service->reserver($this->creerAdherent(), $edition, $this->siteA, $this->now);

        $this->expectException(RegleMetierException::class);
        $this->service->prolonger($pret, $this->now->modify('+1 day'));
    }

    public function testProlongationRefuseeAuDelaDuMaximum(): void
    {
        $pret = $this->service->emprunter($this->creerAdherent(), $this->creerExemplaire($this->creerEdition()), $this->now);
        $this->service->prolonger($pret, $this->now->modify('+1 day'));

        $this->expectException(RegleMetierException::class);
        $this->service->prolonger($pret, $this->now->modify('+2 days'));
    }

    // ---------- Retours et pénalités ----------

    public function testRetourDansLesTempsSansPenalite(): void
    {
        $exemplaire = $this->creerExemplaire($this->creerEdition());
        $pret = $this->service->emprunter($this->creerAdherent(), $exemplaire, $this->now);

        $this->service->retourner($pret, $this->siteA, $this->now->modify('+5 days'));

        $this->assertSame(StatutExemplaire::DISPONIBLE, $exemplaire->getStatut());
        $this->assertCount(0, $this->em->getRepository(Penalite::class)->findBy(['pret' => $pret]));
    }

    public function testRetourEnRetardGenerePenaliteEtBlocage(): void
    {
        $adherent = $this->creerAdherent();
        $pret = $this->service->emprunter($adherent, $this->creerExemplaire($this->creerEdition()), new \DateTimeImmutable('2026-05-01 10:00:00'));

        $this->service->retourner($pret, $this->siteA, new \DateTimeImmutable('2026-05-27 10:00:00'));

        $penalite = $this->em->getRepository(Penalite::class)->findOneBy(['pret' => $pret]);
        $this->assertNotNull($penalite);
        $this->assertSame('RETARD', $penalite->getMotif());
        $this->assertSame('1.00', $penalite->getMontant());
        $this->assertSame('2026-06-01', $adherent->getBloqueJusquau()->format('Y-m-d'));
    }

    public function testRetourServeLePremierDeLaFileDAttente(): void
    {
        [$exemplaire, $pret, $reservationB, $reservationC] = $this->scenarioFileDAttente();

        $this->service->retourner($pret, $this->siteA, $this->now->modify('+5 days'));

        $this->assertSame(StatutReservation::A_RETIRER, $reservationB->getStatut());
        $this->assertSame(StatutReservation::EN_ATTENTE, $reservationC->getStatut());
        $this->assertSame(StatutExemplaire::A_RETIRER, $exemplaire->getStatut());
        $this->assertEquals($this->now->modify('+5 days')->modify('+3 days'), $reservationB->getDateLimiteRetrait());
    }

    public function testRetourVersUnAutreSiteMetEnTransitPuisReception(): void
    {
        $edition = $this->creerEdition();
        $exemplaire = $this->creerExemplaire($edition, $this->siteA);
        $pret = $this->service->emprunter($this->creerAdherent(), $exemplaire, $this->now);
        $reservation = $this->service->reserver($this->creerAdherent(), $edition, $this->siteB, $this->now);

        $this->service->retourner($pret, $this->siteA, $this->now->modify('+5 days'));
        $this->assertSame(StatutExemplaire::EN_TRANSIT, $exemplaire->getStatut());
        $this->assertSame(StatutReservation::A_RETIRER, $reservation->getStatut());

        $this->service->receptionnerTransfert($exemplaire, $this->now->modify('+6 days'));
        $this->assertSame(StatutExemplaire::A_RETIRER, $exemplaire->getStatut());
        $this->assertSame($this->siteB->getId(), $exemplaire->getSiteActuel()->getId());
    }

    public function testSeulLeReservantPeutEmprunterLExemplaireMisDeCote(): void
    {
        [$exemplaire, $pret, $reservationB, $reservationC] = $this->scenarioFileDAttente();
        $this->service->retourner($pret, $this->siteA, $this->now->modify('+5 days'));
        $maintenant = $this->now->modify('+6 days');

        try {
            $this->service->emprunter($reservationC->getAdherent(), $exemplaire, $maintenant);
            $this->fail("Un adhérent qui n'est pas le premier de la file ne doit pas pouvoir emprunter.");
        } catch (RegleMetierException) {
            $this->addToAssertionCount(1);
        }

        $nouveauPret = $this->service->emprunter($reservationB->getAdherent(), $exemplaire, $maintenant);
        $this->assertNotNull($nouveauPret->getId());
        $this->assertSame(StatutReservation::HONOREE, $reservationB->getStatut());
        $this->assertSame(StatutExemplaire::PRETE, $exemplaire->getStatut());
    }

    // ---------- Réservations ----------

    public function testReservationRefuseeSiExemplaireDisponibleSurPlace(): void
    {
        $edition = $this->creerEdition();
        $this->creerExemplaire($edition, $this->siteA);

        $this->expectException(RegleMetierException::class);
        $this->service->reserver($this->creerAdherent(), $edition, $this->siteA, $this->now);
    }

    public function testReservationDeclencheUnTransfertDepuisLAutreSite(): void
    {
        $edition = $this->creerEdition();
        $exemplaire = $this->creerExemplaire($edition, $this->siteB);

        $reservation = $this->service->reserver($this->creerAdherent(), $edition, $this->siteA, $this->now);

        $this->assertSame(StatutReservation::A_RETIRER, $reservation->getStatut());
        $this->assertSame(StatutExemplaire::EN_TRANSIT, $exemplaire->getStatut());
    }

    // ---------- Perte et expiration ----------

    public function testExemplairePerduGenereUnePenalite(): void
    {
        $exemplaire = $this->creerExemplaire($this->creerEdition());
        $pret = $this->service->emprunter($this->creerAdherent(), $exemplaire, $this->now);

        $this->service->declarerPerdu($pret, $this->now->modify('+3 days'));

        $this->assertSame(StatutExemplaire::PERDU, $exemplaire->getStatut());
        $penalite = $this->em->getRepository(Penalite::class)->findOneBy(['pret' => $pret]);
        $this->assertSame('PERTE', $penalite->getMotif());
        $this->assertSame('25.00', $penalite->getMontant());
    }

    public function testExpirationPasseLaReservationSuivante(): void
    {
        [$exemplaire, $pret, $reservationB, $reservationC] = $this->scenarioFileDAttente();
        $this->service->retourner($pret, $this->siteA, $this->now->modify('+5 days'));

        $nb = $this->service->expirerReservations($this->now->modify('+9 days'));

        $this->assertSame(1, $nb);
        $this->assertSame(StatutReservation::EXPIREE, $reservationB->getStatut());
        $this->assertSame(StatutReservation::A_RETIRER, $reservationC->getStatut());
        $this->assertSame(StatutExemplaire::A_RETIRER, $exemplaire->getStatut());
    }

    public function testAnnulerUneReservationMiseDeCotePasseLExemplaireAuSuivant(): void
    {
        [$exemplaire, $pret, $reservationB, $reservationC] = $this->scenarioFileDAttente();
        $this->service->retourner($pret, $this->siteA, $this->now->modify('+5 days'));

        $this->service->annulerReservation($reservationB, $this->now->modify('+6 days'));

        $this->assertSame(StatutReservation::ANNULEE, $reservationB->getStatut());
        $this->assertSame(StatutReservation::A_RETIRER, $reservationC->getStatut());
        $this->assertSame($exemplaire, $reservationC->getExemplaire());
    }

    public function testAnnulerUneReservationDejaAnnuleeEstRefuse(): void
    {
        [, , $reservationB] = $this->scenarioFileDAttente();
        $this->service->annulerReservation($reservationB, $this->now);

        $this->expectException(RegleMetierException::class);
        $this->service->annulerReservation($reservationB, $this->now);
    }

    // ---------- Aides ----------

    /** Un seul exemplaire, prêté ; deux adhérents attendent (B puis C). */
    private function scenarioFileDAttente(): array
    {
        $edition = $this->creerEdition();
        $exemplaire = $this->creerExemplaire($edition, $this->siteA);
        $pret = $this->service->emprunter($this->creerAdherent(), $exemplaire, $this->now);
        $reservationB = $this->service->reserver($this->creerAdherent(), $edition, $this->siteA, $this->now->modify('+1 hour'));
        $reservationC = $this->service->reserver($this->creerAdherent(), $edition, $this->siteA, $this->now->modify('+2 hours'));

        return [$exemplaire, $pret, $reservationB, $reservationC];
    }

    private function creerSite(string $nom): Site
    {
        $site = (new Site())->setNom($nom)->setVille('Agadir');
        $this->em->persist($site);
        $this->em->flush();

        return $site;
    }

    private function creerFormule(int $maxPrets = 3, int $duree = 21, int $maxProlongations = 1): Formule
    {
        $formule = (new Formule())->setNom('Test')->setMaxPrets($maxPrets)->setDureePretJours($duree)
            ->setMaxProlongations($maxProlongations)->setTarifAnnuel('0.00');
        $this->em->persist($formule);
        $this->em->flush();

        return $formule;
    }

    private function creerAdherent(?Formule $formule = null, string $finAbonnement = '2027-01-01'): Adherent
    {
        $adherent = (new Adherent())
            ->setNom('Nom' . bin2hex(random_bytes(3)))
            ->setPrenom('Prenom')
            ->setFormule($formule ?? $this->creerFormule())
            ->setFinAbonnement(new \DateTimeImmutable($finAbonnement));
        $this->em->persist($adherent);
        $this->em->flush();

        return $adherent;
    }

    private function creerEdition(): Edition
    {
        $oeuvre = (new Oeuvre())->setTitre('Titre ' . bin2hex(random_bytes(3)));
        $this->em->persist($oeuvre);
        $edition = (new Edition())->setOeuvre($oeuvre)->setIsbn(sprintf('%013d', random_int(1, 999999999999)));
        $this->em->persist($edition);
        $this->em->flush();

        return $edition;
    }

    private function creerExemplaire(Edition $edition, ?Site $site = null): Exemplaire
    {
        $site ??= $this->siteA;
        $exemplaire = (new Exemplaire())->setEdition($edition)->setSiteOrigine($site)->setSiteActuel($site)
            ->setCodeBarre('T-' . bin2hex(random_bytes(8)));
        $this->em->persist($exemplaire);
        $this->em->flush();

        return $exemplaire;
    }
}