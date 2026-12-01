<?php

namespace App\Service;

/** Résultat de l'import d'un ISBN : statut = cree | complete | ignore | echec. */
final class ResultatImport
{
    public function __construct(
        public readonly string $isbn,
        public readonly string $statut,
        public readonly string $message,
        public readonly ?string $titre = null,
    ) {
    }
}
