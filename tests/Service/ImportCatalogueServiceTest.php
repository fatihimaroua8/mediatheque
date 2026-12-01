<?php

namespace App\Tests\Service;

use App\Entity\Edition;
use App\Entity\Oeuvre;
use App\Service\ImportCatalogueService;
use App\Service\OpenLibraryClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Import Open Library : toutes les réponses HTTP sont simulées, aucun appel réseau. */
class ImportCatalogueServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private int $appels = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get('doctrine')->getManager();
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connexion = $this->em->getConnection();
        while ($connexion->isTransactionActive()) {
            $connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testNormaliserIsbn(): void
    {
        $this->assertSame('9780306406157', ImportCatalogueService::normaliserIsbn('0306406152'), 'ISBN-10 converti en ISBN-13');
        $this->assertSame('9780306406157', ImportCatalogueService::normaliserIsbn('978-0-306-40615-7'));
        $this->assertNull(ImportCatalogueService::normaliserIsbn('9780306406158'), 'clé de contrôle fausse');
        $this->assertNull(ImportCatalogueService::normaliserIsbn('abc'));
    }

    public function testCreeUneFicheDepuisUnIsbn(): void
    {
        $isbn = $this->isbnAleatoire();
        $service = $this->service(fn (string $i) => $this->notice('Titre Import', ['Auteur Test'], 'Éditions Test', '12 March 2009', 'http://img/c.jpg'));

        $r = $service->importer($isbn);

        $this->assertSame('cree', $r->statut);
        $edition = $this->em->getRepository(Edition::class)->findOneBy(['isbn' => $isbn]);
        $this->assertNotNull($edition);
        $this->assertSame('Éditions Test', $edition->getEditeur());
        $this->assertSame(2009, $edition->getAnneePublication());
        $this->assertSame('http://img/c.jpg', $edition->getCouvertureUrl());
        $this->assertSame([['nom' => 'Auteur Test', 'role' => 'auteur']], $edition->getOeuvre()->getContributeurs());
    }

    public function testNoticeIncompleteCreeQuandMemeLaFicheEtLeSignale(): void
    {
        $isbn = $this->isbnAleatoire();
        $service = $this->service(fn (string $i) => $this->notice('Titre Maigre', [], null, null, null));

        $r = $service->importer($isbn);

        $this->assertSame('cree', $r->statut);
        $this->assertStringContainsString('à compléter', $r->message);
    }

    public function testIsbnInvalideRefuseSansAppelReseau(): void
    {
        $service = $this->service(fn (string $i) => $this->notice('X', [], null, null, null));

        $r = $service->importer('9780306406158');

        $this->assertSame('echec', $r->statut);
        $this->assertSame(0, $this->appels);
    }

    public function testIsbnDejaPresentNeRemplitQueLesChampsVides(): void
    {
        $isbn = $this->isbnAleatoire();
        $oeuvre = (new Oeuvre())->setTitre('Déjà là');
        $this->em->persist($oeuvre);
        $edition = (new Edition())->setOeuvre($oeuvre)->setIsbn($isbn)->setEditeur('Gallimard');
        $this->em->persist($edition);
        $this->em->flush();
        $service = $this->service(fn (string $i) => $this->notice('Autre titre', ['X'], 'Autre éditeur', '1999', null));

        $r = $service->importer($isbn);

        $this->assertSame('complete', $r->statut);
        $this->assertSame('Gallimard', $edition->getEditeur(), 'la valeur du catalogue prime');
        $this->assertSame(1999, $edition->getAnneePublication());
        $this->assertSame('Déjà là', $edition->getOeuvre()->getTitre());
    }

    public function testNoticeIntrouvable(): void
    {
        $service = $this->service(fn (string $i) => null);

        $r = $service->importer($this->isbnAleatoire());

        $this->assertSame('echec', $r->statut);
    }

    public function testOpenLibraryInjoignableNeCreeRien(): void
    {
        $isbn = $this->isbnAleatoire();
        $client = new OpenLibraryClient(new MockHttpClient(function () {
            throw new TransportException('réseau coupé');
        }));
        $service = new ImportCatalogueService($this->em, $client);

        $r = $service->importer($isbn);

        $this->assertSame('echec', $r->statut);
        $this->assertNull($this->em->getRepository(Edition::class)->findOneBy(['isbn' => $isbn]));
    }

    public function testUneErreurDansLeLotNeBloquePasLesAutres(): void
    {
        $a = $this->isbnAleatoire();
        $b = $this->isbnAleatoire();
        $service = $this->service(fn (string $i) => $this->notice('Titre ' . $i, ['A'], 'E', '2000', null));

        $resultats = $service->importerLot("$a\nPAS-UN-ISBN\n$b\n$a");

        $this->assertSame(['cree', 'echec', 'cree'], array_map(fn ($r) => $r->statut, $resultats), 'le doublon du lot est ignoré');
    }

    // ---------- Aides ----------

    /** @param callable(string): ?array $notices renvoie la notice (ou null) pour un ISBN-13 */
    private function service(callable $notices): ImportCatalogueService
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($notices): MockResponse {
            ++$this->appels;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $cle = $query['bibkeys'] ?? '';
            $notice = $notices(substr($cle, 5));

            return new MockResponse(json_encode($notice === null ? new \stdClass() : [$cle => $notice]), ['response_headers' => ['content-type: application/json']]);
        });

        return new ImportCatalogueService($this->em, new OpenLibraryClient($http));
    }

    private function notice(string $titre, array $auteurs, ?string $editeur, ?string $date, ?string $couverture): array
    {
        $n = ['title' => $titre, 'authors' => array_map(fn ($nom) => ['name' => $nom], $auteurs)];
        if ($editeur !== null) {
            $n['publishers'] = [['name' => $editeur]];
        }
        if ($date !== null) {
            $n['publish_date'] = $date;
        }
        if ($couverture !== null) {
            $n['cover'] = ['medium' => $couverture];
        }

        return $n;
    }

    private function isbnAleatoire(): string
    {
        $douze = '978' . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
        $somme = 0;
        for ($i = 0; $i < 12; ++$i) {
            $somme += (int) $douze[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return $douze . ((10 - $somme % 10) % 10);
    }
}
