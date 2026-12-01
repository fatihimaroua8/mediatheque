<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client minimal de l'API Open Library (gratuite, sans clé).
 * Les erreurs réseau ou HTTP remontent sous forme d'exceptions Symfony HttpClient.
 */
class OpenLibraryClient
{
    private const URL = 'https://openlibrary.org/api/books';

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * @return array{titre: string, auteurs: list<string>, editeur: ?string, annee: ?int, couverture: ?string}|null
     *         null si Open Library ne connaît pas cet ISBN
     */
    public function chercher(string $isbn13): ?array
    {
        $data = $this->http->request('GET', self::URL, [
            'query' => ['bibkeys' => 'ISBN:' . $isbn13, 'format' => 'json', 'jscmd' => 'data'],
            'headers' => ['User-Agent' => 'MediathequeApp/1.0 (PFE Challenge EMC)'],
            'timeout' => 8,
        ])->toArray();

        $notice = $data['ISBN:' . $isbn13] ?? null;
        if (!is_array($notice) || empty($notice['title']) || !is_string($notice['title'])) {
            return null;
        }

        $auteurs = [];
        foreach ($notice['authors'] ?? [] as $a) {
            if (is_array($a) && !empty($a['name']) && is_string($a['name'])) {
                $auteurs[] = trim($a['name']);
            }
        }

        $editeur = $notice['publishers'][0]['name'] ?? null;
        $editeur = is_string($editeur) && trim($editeur) !== '' ? mb_substr(trim($editeur), 0, 150) : null;

        $annee = null;
        if (is_string($notice['publish_date'] ?? null) && preg_match('/\b(\d{4})\b/', $notice['publish_date'], $m)) {
            $annee = (int) $m[1];
        }

        $couverture = $notice['cover']['medium'] ?? $notice['cover']['large'] ?? $notice['cover']['small'] ?? null;
        $couverture = is_string($couverture) && mb_strlen($couverture) <= 500 ? $couverture : null;

        return [
            'titre' => mb_substr(trim($notice['title']), 0, 255),
            'auteurs' => $auteurs,
            'editeur' => $editeur,
            'annee' => $annee,
            'couverture' => $couverture,
        ];
    }
}
