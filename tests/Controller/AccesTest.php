<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Contrôle d'accès du niveau 3 : pages publiques, espace adhérent, comptoir, back-office. */
class AccesTest extends WebTestCase
{
    private ?User $user = null;

    protected function tearDown(): void
    {
        if ($this->user !== null) {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $em->remove($em->find(User::class, $this->user->getId()));
            $em->flush();
            $this->user = null;
        }
        parent::tearDown();
    }

    public function testCataloguePublicAccessibleSansConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/catalogue');

        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('pagesProtegees')]
    public function testPagesProtegeesRedirigentVersLogin(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertResponseRedirects('/login');
    }

    public static function pagesProtegees(): iterable
    {
        yield 'espace adhérent' => ['/mon-espace'];
        yield 'comptoir' => ['/biblio'];
        yield 'statistiques' => ['/stats'];
        yield 'back-office' => ['/admin'];
    }

    public function testUnAdherentNAccedePasAuComptoirNiAuxStatistiques(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADHERENT']));

        $client->request('GET', '/biblio');
        $this->assertResponseStatusCodeSame(403);
        $client->request('GET', '/stats');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testUnBibliothecaireAccedeAuComptoirEtAuxStatistiques(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_BIBLIOTHECAIRE']));

        $client->request('GET', '/biblio');
        $this->assertResponseIsSuccessful();
        $client->request('GET', '/stats');
        $this->assertResponseIsSuccessful();
    }

    private function creerUtilisateur(array $roles): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->user = (new User())->setEmail('test-' . bin2hex(random_bytes(4)) . '@mediatheque.test')->setRoles($roles)->setPassword('x');
        $em->persist($this->user);
        $em->flush();

        return $this->user;
    }
}
