# Modèle de données

## Diagramme

```mermaid
erDiagram
    SITE ||--o{ EXEMPLAIRE : "site d'origine"
    SITE ||--o{ EXEMPLAIRE : "site actuel"
    OEUVRE ||--|{ EDITION : "a pour éditions"
    EDITION ||--|{ EXEMPLAIRE : "possède"
    FORMULE ||--o{ ADHERENT : "souscrite par"
    USER |o--o| ADHERENT : "compte de connexion"
    ADHERENT ||--o{ PRET : "emprunte"
    EXEMPLAIRE ||--o{ PRET : "est prêté"
    ADHERENT ||--o{ RESERVATION : "réserve"
    EDITION ||--o{ RESERVATION : "est réservée"
    SITE ||--o{ RESERVATION : "site de retrait"
    EXEMPLAIRE |o--o{ RESERVATION : "mis de côté pour"
    ADHERENT ||--o{ PENALITE : "doit"
    PRET |o--o{ PENALITE : "génère"

    OEUVRE {
        int id
        string titre
        json contributeurs
    }
    EDITION {
        int id
        string isbn
        enum type
        string editeur
        int anneePublication
        string couvertureUrl
    }
    EXEMPLAIRE {
        int id
        string codeBarre
        enum statut
        int version
    }
    FORMULE {
        int id
        string nom
        int maxPrets
        int dureePretJours
        int maxProlongations
        decimal tarifAnnuel
    }
    ADHERENT {
        int id
        string nom
        string prenom
        date finAbonnement
        date bloqueJusquau
    }
    PRET {
        int id
        datetime dateDebut
        datetime dateEcheance
        datetime dateRetour
        int nbProlongations
    }
    RESERVATION {
        int id
        datetime creeLe
        enum statut
        datetime dateLimiteRetrait
    }
    PENALITE {
        int id
        string motif
        decimal montant
        bool reglee
    }
```

## Explication des choix

- **Œuvre / Édition / Exemplaire** : trois niveaux pour séparer ce qu'est un document (l'œuvre), sa publication concrète (l'édition : ISBN, éditeur, support livre, BD ou DVD) et l'objet physique prêtable (l'exemplaire, avec son code-barres et son site). On catalogue une œuvre une fois, quel que soit le nombre d'éditions ou d'exemplaires.
- **Deux sites sur l'exemplaire** : `siteOrigine` (à qui il appartient) et `siteActuel` (où il se trouve), ce qui permet de gérer la circulation entre médiathèques sans perdre sa provenance.
- **Statut de l'exemplaire** : DISPONIBLE, PRETE, A_RETIRER (mis de côté pour un réservant), EN_TRANSIT, PERDU, ABIME. Un exemplaire perdu ou abîmé sort de la circulation.
- **Formule** : porte toutes les règles qui varient selon l'abonnement (nombre de prêts, durée, prolongations), pour les modifier sans toucher au code.
- **Prêt** : on conserve l'historique complet (date de retour renseignée à la clôture) au lieu de supprimer les prêts terminés. Cela permet les statistiques (rotation, documents jamais empruntés).
- **Réservation** : liée à une **édition** et non à un exemplaire ; l'exemplaire n'est renseigné qu'au moment où il est mis de côté. La file d'attente est l'ordre de `creeLe`.
- **Pénalité** : table séparée liée à l'adhérent et, le cas échéant, au prêt, avec un motif (RETARD, PERTE, DEGRADATION), afin de suivre ce qui est réglé ou non.
- **Verrou de version** sur `Exemplaire` (`#[ORM\Version]`) en plus du verrou pessimiste utilisé par le service : double protection contre les modifications concurrentes.
- **Comptes** : `User` (connexion et rôles) est séparé de `Adherent` (données métier). Un bibliothécaire ou un administrateur n'est pas forcément adhérent.