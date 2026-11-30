# Médiathèque — PFE Challenge EMC (Sujet 4)

Réseau de 2 médiathèques : catalogue (œuvres / éditions / exemplaires), adhérents et formules, prêts, retours, prolongations, réservations, pénalités, transferts entre sites.

## Contexte et priorités
- Stack imposée (containerized in docker): Symfony 7.4, PHP 8.3, MySQL 8, Doctrine ORM + migrations. Front : Twig + Stimulus/Turbo.
- Travail solo, deadline **mercredi 2 décembre 2026 22h00 (Maroc)**. Temps très court.
- Priorité : règles métier correctes + tests + historique Git propre > nombre de fonctionnalités.
- Niveaux cumulatifs : L1 modèle/fixtures/back-office → L2 règles + tests → L3 comptes/catalogue/stats → L4 Open Library → L5 Docker + INSTALL.md.
- Ne passe au niveau suivant que si le niveau courant est vert (tests + commit).

## Langues
- Code, noms, commits : anglais. Interface utilisateur, `docs/*.md`, `INSTALL.md` : français.

## Architecture (volontairement simple)
`Controller (fin) → Service (un cas d'usage) → Entity / Repository`

- Controllers : valident l'entrée, appellent UN service, rendent une vue. Aucune règle métier.
- Services (`src/Service`) : un cas d'usage par méthode publique, transaction via `EntityManager::wrapInTransaction`.
- Entités : protègent leurs propres transitions d'état (ex. `Copy::markLoaned()` lève une exception si l'exemplaire n'est pas disponible). Pas de setters publics sur les statuts.
- Enums PHP 8.1 pour tous les statuts et rôles (`src/Enum`).
- Exceptions métier dédiées (`src/Exception`), jamais de `\Exception` générique.
- Repositories : requêtes uniquement, aucune règle métier.

### Patterns autorisés (seulement s'ils résolvent un vrai problème ici)
| Pattern                            | Où                                                           |
| ---------------------------------- | ------------------------------------------------------------ |
| Service layer                      | LoanService, ReservationService, PenaltyService, TransferService, StatsService |
| Repository                         | Doctrine, une classe par agrégat qui a des requêtes          |
| State via Enum + méthodes d'entité | CopyStatus, ReservationStatus, LoanStatus                    |
| Adapter / Gateway                  | `BookMetadataProvider` (interface) ← `OpenLibraryClient`     |
| Voter                              | droits renouveler / annuler / voir                           |
| Console command                    | expiration des réservations, calcul des pénalités            |

### Interdits pour ce MVP
CQRS, event sourcing, bus de messages, architecture hexagonale complète, classes abstraites génériques, factory pour tout, interfaces à une seule implémentation sans besoin de test ou d'échange. Une abstraction n'est créée que s'il existe déjà une 2e implémentation ou un besoin réel de doublure en test.

### SOLID, appliqué sans zèle
- S : un service = une responsabilité (prêt ≠ réservation ≠ pénalité).
- O : formules d'abonnement = données (`SubscriptionPlan`), pas des `if` par formule.
- L : respecter les contrats des interfaces (ex. provider Open Library et son faux de test).
- I : pas d'interface fourre-tout ; interfaces petites.
- D : injecter les dépendances par le constructeur ; injecter l'heure via `Symfony\Component\Clock\ClockInterface` pour tester les retards et expirations.

## Règles métier (invariants à ne jamais casser)
1. Prêt refusé si : plafond `maxLoans` atteint, adhésion expirée, pénalité impayée, exemplaire non `available`.
2. `dueAt = borrowedAt + plan.loanDays`.
3. La réservation porte sur l'**édition**, pas l'exemplaire. File ordonnée par `createdAt ASC, id ASC`.
4. Au retour : premier `waiting` → `ready` + exemplaire `reserved_hold` + `readyUntil` (5 jours) ; sinon `available`.

## Git Commits

follow these commits convention  : 

```
feat(frontend): add login form
fix(backend): handle null user in auth service
refactor(database): rename users table columns
ci(devops): add GitHub Actions build step
docs: update README setup steps
```

- Never delete ANY branch (feature, fix, hotfix, develop, main, release). Keep every branch locally and on the remote for traceability.
- Never rewrite pushed history (no rebase or force-push on shared branches).