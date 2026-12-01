# Journal des décisions

Chaque entrée est datée. Les hypothèses sont prises pour avancer vite : elles sont modifiables dans le code (valeurs en constantes ou dans la table `Formule`).

## 2026-12-02 : cadrage

- **Sujet choisi : la médiathèque** (réseau de 2 sites). Raison : règles métier claires et testables, API externe (Open Library) sans clé ni compte, donc un niveau 4 réalisable rapidement.
- **Priorité** : niveaux 1 et 2 solides avec tests, avant l'interface (niveau 3). Un niveau bâclé vaut moins qu'un niveau terminé et testé.
- **Stack** : Symfony 7.4, PHP 8.2, MySQL 8 (Docker), Doctrine ORM et migrations, PHPUnit.

## 2026-12-02 : règles métier (niveau 2)

- **Prêt** : refusé si l'abonnement est expiré, si l'adhérent est bloqué, si sa limite de prêts simultanés (selon la formule) est atteinte, ou s'il a déjà un prêt en retard.
- **Concurrence** : chaque opération s'exécute dans une transaction avec un verrou pessimiste (`SELECT … FOR UPDATE`) sur l'exemplaire. Deux adhérents ne peuvent pas emprunter le même exemplaire au même moment.
- **Prolongation** : accordée seulement si personne n'attend le document (aucune réservation EN_ATTENTE sur l'édition), si le maximum de la formule n'est pas atteint et si le prêt n'est pas en retard.
- **Pénalité de retard** : 0,20 par jour de retard (jour entamé = jour dû), créée au retour. L'adhérent est bloqué pour de nouveaux prêts pendant autant de jours que le retard.
- **Perte et dégradation** : pénalité forfaitaire (livre 25, BD 20, DVD 30 pour une perte ; 10 pour une dégradation). L'exemplaire passe à PERDU ou ABIME et sort de la circulation.
- **Concurrence entre la file et le prêt direct** : un exemplaire mis de côté (A_RETIRER) ne peut être emprunté que par le réservant concerné.

## 2026-12-02 : niveau 3 (produit)

- **Rôles** : `ROLE_ADHERENT` et `ROLE_BIBLIOTHECAIRE` sont indépendants ; `ROLE_ADMIN` inclut le bibliothécaire. Le catalogue est public, `/mon-espace` exige un adhérent, `/biblio`, `/stats` et `/admin` exigent un bibliothécaire. Sites et formules sont réservés à l'administrateur.
- **Prêts et réservations en lecture seule dans le back-office** : toute modification passe par `PretService` (comptoir ou espace adhérent), afin qu'aucune règle métier ne puisse être contournée par un formulaire d'administration.
- **Annulation d'une réservation** : une réservation `A_RETIRER` annulée libère l'exemplaire, qui est proposé au suivant de la file ou redevient disponible. Cette règle est dans `PretService::annulerReservation` et testée.
- **Taux de rotation** : prêts des 12 derniers mois divisés par le nombre d'exemplaires, par type de document. « Jamais empruntés » = éditions ayant des exemplaires mais aucun prêt, tous temps confondus.
- **Recherche du catalogue** : `LIKE` sur titre, ISBN, éditeur et contributeurs. Limite : les contributeurs sont stockés en JSON, où les accents sont échappés ; une recherche sur un auteur accentué peut échouer. Avec plus de temps : entité `Contributeur` normalisée ou index plein texte.
- **Limite connue** : le back-office ne crée pas de compte de connexion (mot de passe) ; les comptes viennent des fixtures.

## Réponses aux questions à trancher

### Deux éditions d'un même roman sont-elles la même œuvre ?

Oui. L'**œuvre** représente le texte ou le film en lui-même, l'**édition** une publication précise (éditeur, ISBN, support). Deux éditions du même roman partagent donc la même œuvre, ce qui évite les doublons dans le catalogue public et regroupe les statistiques. En revanche, l'emprunt et la réservation portent sur l'**édition** : un lecteur qui veut le DVD ne doit pas être servi avec le livre. Limite assumée : un adhérent qui accepterait n'importe quelle édition devra réserver chacune d'elles.

### Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?

Oui. La réservation indique un **site de retrait**. Si un exemplaire est disponible sur l'autre site, il est attribué immédiatement et passe à EN_TRANSIT ; la réception sur le site de retrait le met à disposition (A_RETIRER). Si un exemplaire est disponible sur le site de retrait lui-même, la réservation est refusée : il suffit de l'emprunter.

### Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?

**3 jours** à partir de sa mise à disposition, **5 jours** s'il doit d'abord être transféré d'un site à l'autre (délai de transfert inclus). Passé ce délai, la réservation passe à EXPIREE et l'exemplaire est attribué à la personne suivante dans la file, ou redevient disponible. Les valeurs sont des constantes de `PretService`. L'expiration est déclenchée par `expirerReservations()`, prévue pour être appelée par une commande planifiée.

### Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?

Dans l'**œuvre**, une liste JSON de contributeurs `{nom, role}` (auteur, traducteur, illustrateur, réalisateur…). C'est simple et suffisant pour afficher et rechercher. Limite connue : un contributeur n'est pas une entité réutilisable, donc on ne peut pas lister proprement « toutes les œuvres de Victor Hugo » sans normalisation. Avec plus de temps, on créerait une entité `Contributeur` et une table de liaison avec le rôle.

### Que faire quand Open Library renvoie des données incomplètes ou différentes de celles du catalogue ?

(Implémenté au niveau 4, `ImportCatalogueService`.) Les données **saisies dans le catalogue priment** : un import ne remplit que les champs vides et ne remplace jamais une valeur existante. Si la notice est incomplète (pas de couverture ou d'éditeur), la fiche est créée avec ce qui est disponible et créée avec un message « à compléter : … » plutôt que refusée (pas de colonne dédiée, faute de temps pour une migration). Un ISBN-10 est converti en ISBN-13 pour éviter les doublons ; une œuvre de même titre est réutilisée, ce qui peut fusionner à tort deux œuvres homonymes. Un import crée l'œuvre et l'édition, pas les exemplaires (à ajouter au back-office). Lot limité à 30 ISBN pour borner la durée de la requête. Dans un import par lot, chaque ISBN est traité séparément : une erreur ne bloque pas les autres et un compte rendu liste créés, ignorés et échecs.

## Hypothèses retenues

- Un adhérent dont l'abonnement est expiré ne peut ni emprunter, ni prolonger, ni réserver.
- Une réservation est limitée à une par adhérent et par édition ; réserver un document déjà emprunté par soi-même est refusé.
- Les dates de retard et de blocage se calculent en jours calendaires.
- Les données de démonstration sont générées de façon reproductible (`mt_srand(42)`) pour des démonstrations stables.