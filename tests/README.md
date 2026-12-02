# Tests — Médiathèque

Suite PHPUnit organisée par niveau de test. Les tests s'exécutent dans Docker pour disposer de l'extension `intl` et de MySQL 8.

## Commande

```bash
docker compose exec -e APP_ENV=test php php bin/phpunit
```

En CLI locale, le test EasyAdmin peut être ignoré faute d'extension `intl`.

## Organisation

| Dossier / fichier | Couverture |
|---|---|
| `tests/Unit/` | `LoanPolicy`, transitions d'état, client Open Library |
| `tests/Service/CirculationServiceTest.php` | plafonds, file de réservation, prolongations, transferts |
| `tests/Service/EditionImportServiceTest.php` | import ISBN, exemplaires par site, lot, doublons |
| `tests/Feature/AdherentJourneyTest.php` | demande → approbation → retrait → retour, retard |
| `tests/Feature/TransferJourneyTest.php` | transfert automatique, réception, annulation |
| `tests/Feature/PenaltyJourneyTest.php` | exemplaire perdu ou abîmé |
| `tests/Command/ExpirationCommandsTest.php` | commandes planifiées, `--dry-run`, idempotence |
| `tests/Controller/ClientBorrowingFlowTest.php` | parcours HTTP complet |
| `tests/Controller/IsbnImportControllerTest.php` | accès et formulaires d'import Open Library |
| `tests/Controller/AdminClientOnboardingTest.php` | création d'un client et de son abonnement dans EasyAdmin |

## Dernier rejeu

| Date | Résultat |
|---|---|
| 2026-12-02 | **OK (64 tests, 239 assertions)** |

Les lignes `AccessDeniedHttpException` affichées pendant l'exécution sont attendues : elles correspondent aux tests d'autorisation par rôle.

## Audit manuel des parcours

En complément des tests automatisés, un audit des endpoints et des performances a été réalisé pour les trois rôles : voir [`docs/QA_AUDIT.md`](../docs/QA_AUDIT.md). Il recense les codes HTTP, la présence des jetons CSRF, les actions testées et l'anomalie favicon, désormais corrigée.
