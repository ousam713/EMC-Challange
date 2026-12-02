# Gestion de la concurrence

Ce document explique comment l'application évite les incohérences lorsque plusieurs
utilisateurs agissent en même temps : deux bibliothécaires qui approuvent la même demande, deux
adhérents qui se disputent le dernier exemplaire, un retour qui arrive pendant qu'une réservation
est servie, etc.

Le principe retenu est simple : **une transaction par cas d'usage** et des **verrous pessimistes
sur les lignes critiques**. Il n'y a pas de versioning optimiste (`@Version`) ni de bus de
messages : l'application est un monolithe Symfony qui s'appuie sur MySQL 8.

---

## 1. Couche 1 — Transaction par cas d'usage

Toute méthode de service qui modifie l'état est enveloppée dans
`EntityManager::wrapInTransaction()`. Si une règle métier lève une exception, la transaction est
annulée et **rien n'est partiellement écrit** (pas de prêt créé sans exemplaire marqué emprunté,
pas de pénalité créée sans retour, etc.).

| Service | Méthodes transactionnelles |
|---|---|
| `src/Service/LoanService.php` | `checkout`, `checkoutReservation`, `returnLoan`, `renew`, `markOverdue`, `closeAsUnavailable` |
| `src/Service/LoanRequestService.php` | `request`, `approve`, `reject`, `cancel`, `expireApproval` |
| `src/Service/ReservationService.php` | `reserve`, `cancel`, `expire` |
| `src/Service/TransferService.php` | `request`, `approve`, `reject`, `complete`, `cancel` |
| `src/Service/EditionImportService.php` | import unitaire / par lot |

Exemple typique (`src/Service/LoanRequestService.php:64-87`) :

```php
return $this->entityManager->wrapInTransaction(function (): void {
    $rules = $this->eligibilityService->assertCanBorrow($client);
    $copy  = $this->copyAvailabilityService->requireAvailableCopy($edition, $library, true);
    $copy->markReservedHold();
    $request->approve($librarian, /* ... */, $copy);
    $this->recordHistory($request, RequestStatus::APPROVED, $librarian);
    $this->entityManager->flush();
});
```

---

## 2. Couche 2 — Verrous pessimistes sur les lignes critiques

Là où deux transactions pourraient lire **la même ligne disponible** et la modifier, un verrou
`SELECT ... FOR UPDATE` est posé via `Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE`. La deuxième
transaction attend que la première ait validé, puis relit l'état réel.

### Exemplaires

`src/Repository/CopyRepository.php` :

- `findAvailableForEditionAndLibrary(Edition, Library, bool $lock)` — verrou optionnel à la
  ligne 45-47 ;
- `findAnyAvailableForEdition(Edition, bool $lock)` — verrou optionnel à la ligne 81-83.

Les deux requêtes excluent déjà les exemplaires concernés par un transfert actif
(`requested`, `approved`, `in_transit`).

### File de réservation

`src/Repository/ReservationRepository.php:54-56` :

- `findNextWaiting(Edition, Library, bool $lock)` — verrouille la **tête de file** (`status =
  waiting`, tri `reservedAt ASC, id ASC`).

### Points d'appel

| Cas d'usage | Appel verrouillé |
|---|---|
| Approbation d'une demande | `LoanRequestService::approve()` → `requireAvailableCopy(..., true)` (`src/Service/LoanRequestService.php:76`) |
| Service de la file au retour | `ReservationService::offerNext()` → `findNextWaiting(..., true)` puis `findAvailableCopy(..., true)` (`src/Service/ReservationService.php:103-114`) |

Le scénario protégé est le suivant :

1. Deux bibliothécaires approuvent deux demandes qui visent le **dernier** exemplaire du site.
2. La première transaction verrouille l'exemplaire, le passe en `reserved_hold` et valide.
3. La seconde transaction attend le verrou, relit l'exemplaire (désormais `reserved_hold`), ne le
   trouve plus dans `findAvailable...` et échoue proprement avec `NoCopyAvailableException`.

Sans verrou, les deux transactions auraient pu lire le même exemplaire `available` et se
l'affecter toutes les deux.

---

## 3. Couche 3 — Gardes d'état portées par les entités

Les statuts ne sont jamais modifiables par un setter public. Chaque transition passe par une
méthode nommée qui vérifie l'état courant et lève une exception métier dédiée en cas de
transition invalide. C'est la dernière barrière si une entité a été chargée avant qu'une autre
transaction ne la modifie.

`src/Entity/Copy.php` :

| Méthode | Transition autorisée |
|---|---|
| `markLoaned()` (l. 146) | `available` ou `reserved_hold` → `borrowed` |
| `markReturned()` (l. 155) | `borrowed` → `available` |
| `markReservedHold()` (l. 164) | `available` → `reserved_hold` |
| `releaseHold()` (l. 173) | `reserved_hold` → `available` |
| `markInTransit()` (l. 191) | `available` ou `reserved_hold` → `in_transit` |

`InvalidCopyTransitionException` est levée sinon. Les entités `Loan`, `Reservation`,
`LoanRequest` et `Transfer` suivent le même modèle (enums + méthodes de transition).

---

## 4. Ce qui est couvert

- **Deux approbations concurrentes du dernier exemplaire** : verrou pessimiste sur l'exemplaire,
  la seconde échoue sans double affectation.
- **Deux réservations concurrentes servies par la file** : verrou sur `findNextWaiting`, une
  seule réservation passe en `ready` avec un exemplaire donné.
- **Retour pendant qu'une réservation attend** : `returnLoan` valide le retour, puis
  `handleReturnedCopy` → `offerNext` verrouille la tête de file et l'exemplaire avant de les
  apparier (`src/Service/LoanService.php:155-156`).
- **Cohérence en cas d'erreur** : la transaction annule tout travail partiel.

---

## 5. Limites assumées

Ces points sont connus et acceptés pour le MVP ; ils sont à mentionner à l'oral comme une lecture
critique du rendu.

1. **Pas de versioning optimiste.** On s'appuie uniquement sur les verrous pessimistes. Cela suffit
   ici, mais un `@Version` serait utile pour détecter les écritures perdues hors des points
   verrouillés.
2. **Isolation par défaut.** Aucun `transaction_isolation` n'est configuré dans `config/` ; on
   utilise le niveau par défaut de MySQL (REPEATABLE READ) plus les verrous explicites.
3. **Création de demande non verrouillée.** `LoanRequestService::request()` lit un exemplaire
   disponible **sans** `lock: true` (`src/Service/LoanRequestService.php:39`). C'est volontaire :
   l'exemplaire est réellement immobilisé à l'approbation, qui, elle, est verrouillée. Le risque
   résiduel est qu'un transfert soit demandé en double ; l'approbation reste le point sûr.
4. **Compteurs non verrouillés.** `countOpenForClient` (plafond de prêts) et `countWaiting`
   (position dans la file) sont lus sans verrou. Sous forte parallélisation, une position de file
   ou un plafond pourrait dériver légèrement. La file est recalculée par `recomputeQueue()`.
5. **Aucun test de concurrence.** Les tests couvrent les règles métier séquentiellement
   (`tests/Unit`, `tests/Service`, `tests/Feature`), mais pas l'exécution réellement parallèle de
   deux transactions. Les scénarios **k6** sont en lecture seule : ils mesurent la charge mais ne
   provoquent pas d'écritures concurrentes et ne remplacent donc pas un test de verrou.

---

## 6. Pistes d'amélioration

- Ajouter un test d'intégration qui lance deux connexions et vérifie qu'une seule obtient
  l'exemplaire.
- Verrouiller aussi le chemin `LoanRequestService::request()` si les transferts doivent être
  strictement uniques par exemplaire.
- Envisager `@Version` sur `Copy` pour les mises à jour hors service (back-office EasyAdmin).
