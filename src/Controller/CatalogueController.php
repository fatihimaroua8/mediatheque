<?php

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Enum\StatutExemplaire;
use App\Enum\TypeDocument;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CatalogueController extends AbstractController
{
    private const PAR_PAGE = 24;

    #[Route('/', name: 'app_home')]
    public function home(): Response
    {
        return $this->redirectToRoute('app_catalogue');
    }

    #[Route('/catalogue', name: 'app_catalogue')]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $type = TypeDocument::tryFrom((string) $request->query->get('type', ''));
        $page = max(1, $request->query->getInt('page', 1));

        $qb = $em->createQueryBuilder()
            ->select('e', 'o')
            ->from(Edition::class, 'e')
            ->join('e.oeuvre', 'o')
            ->orderBy('o.titre', 'ASC')
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE + 1);

        if ($q !== '') {
            // Recherche sur titre, ISBN, éditeur et contributeurs (stockés en JSON texte).
            $qb->andWhere('o.titre LIKE :q OR e.isbn LIKE :q OR e.editeur LIKE :q OR o.contributeurs LIKE :q')
                ->setParameter('q', '%' . addcslashes($q, '%_') . '%');
        }
        if ($type !== null) {
            $qb->andWhere('e.type = :type')->setParameter('type', $type);
        }

        $editions = $qb->getQuery()->getResult();
        $suivante = count($editions) > self::PAR_PAGE;
        $editions = array_slice($editions, 0, self::PAR_PAGE);

        return $this->render('catalogue/index.html.twig', [
            'editions' => $editions,
            'dispos' => $this->disponibilites($em, $editions),
            'q' => $q,
            'type' => $type,
            'types' => TypeDocument::cases(),
            'page' => $page,
            'suivante' => $suivante,
        ]);
    }

    #[Route('/catalogue/{id}', name: 'app_edition', requirements: ['id' => '\d+'])]
    public function show(Edition $edition, EntityManagerInterface $em): Response
    {
        $exemplaires = $em->getRepository(Exemplaire::class)->findBy(['edition' => $edition], ['siteActuel' => 'ASC']);

        return $this->render('catalogue/show.html.twig', [
            'edition' => $edition,
            'exemplaires' => $exemplaires,
            'sites' => $em->getRepository(\App\Entity\Site::class)->findAll(),
        ]);
    }

    /**
     * Nombre d'exemplaires disponibles par édition, en une seule requête.
     *
     * @param Edition[] $editions
     * @return array<int, int>
     */
    private function disponibilites(EntityManagerInterface $em, array $editions): array
    {
        if ($editions === []) {
            return [];
        }
        $rows = $em->createQuery(
            'SELECT IDENTITY(x.edition) AS eid, COUNT(x.id) AS n FROM ' . Exemplaire::class . ' x
             WHERE x.edition IN (:eds) AND x.statut = :s GROUP BY x.edition'
        )->setParameter('eds', $editions)->setParameter('s', StatutExemplaire::DISPONIBLE)->getArrayResult();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['eid']] = (int) $r['n'];
        }

        return $out;
    }
}
