# FORMACTIV — API (Symfony 7.4 + API Platform 4)

API REST de la plateforme FORMACTIV, préfixe `http://127.0.0.1:8000/api/v1`. Le contrat commun est dans `../PROJET.md`.

## Démarrage (Windows / XAMPP, PHP 8.2 avec pdo_sqlite, sodium, intl, openssl)

```bash
composer install
php bin/console lexik:jwt:generate-keypair --skip-if-exists   # clés RS256 dans config/jwt/
composer db-reset          # schema:drop + schema:create + fixtures:load (base SQLite var/data.db)
composer serve             # = php -S 127.0.0.1:8000 -t public public/router.php
# ou : symfony serve --no-tls --port=8000
```

`php -S 127.0.0.1:8000 -t public` (sans routeur) marche aussi pour toutes les routes du contrat. Il ne sert
en revanche pas les URI qui contiennent un point, comme `/api/v1/docs.jsonopenapi`.

Documentation OpenAPI / Swagger : <http://127.0.0.1:8000/api/v1/docs>

## Comptes de démonstration (mot de passe `Formactiv2026!`)

| Rôle | E-mail | Données utiles |
|---|---|---|
| Admin | admin@formactiv.fr | journal d'audit, utilisateurs |
| Responsable | responsable@formactiv.fr | sessions et transitions, exports |
| Formateur | formateur@formactiv.fr | 2 sessions CLOTUREE à évaluer (dont 1 avec un brouillon partiel) |
| Apprenant | apprenant@formactiv.fr | Claire Martin : 1 certificat, 1 attestation, sessions à venir, en cours, à évaluer, désistement |
| Client | client@formactiv.fr | Nexalis Industries (7 salariés dont Claire) |

Les dates sont calculées à partir du jour du chargement. Relancez `composer db-reset` pour repartir d'un jeu propre :
les identifiants restent alors identiques d'un chargement à l'autre.

## Tests

```bash
php bin/phpunit            # 25 tests : var/test.db est recréée et remplie par les fixtures, chaque test est rollbacké (DAMA)
```

## Organisation

- `src/Entity` : entités du MLD (§ 4), plus la table technique `RefreshToken`.
- `src/Controller` : contrôleurs fins (lecture et validation de forme, voter, puis appel au service).
- `src/Service` : règles métier. `InscriptionService` (RG03/RG08, transaction et verrou pessimiste), `EvaluationService`
  (RG04/RG12, brouillon et validation), `CertificationService` (RG05, PDF dompdf, URL signées HMAC de 15 min),
  `AnonymisationService` (RG06/RG13), `ExportService` (RG16), `DashboardService`, `RgpdService`, `AuditLogger` (RG15),
  `AuthService` (verrouillage après 5 échecs, jetons de rafraîchissement).
- `src/Security/Voter` : matrice § 1.9, sans hiérarchie de rôles (l'admin ne peut pas évaluer).
- `src/Workflow/SessionWorkflowGuard.php` : gardes du workflow `session` (RG02, clôture après la date de fin…).
- API Platform expose `GET/POST/PATCH /competences` et `GET /entreprises` (le périmètre RG07 est filtré par une extension Doctrine).
  Les autres routes sont des contrôleurs Symfony qui produisent le même format (`{member, totalItems}`, erreurs RFC 7807).
- Messenger : les messages `GenererCertificationMessage` et `ConfirmationInscriptionMessage` sont traités en `sync://` par défaut.
  Pour un vrai traitement asynchrone : `MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=1`, puis `php bin/console messenger:consume async`.
- Tâche RGPD quotidienne : `php bin/console app:rgpd:purge [--dry-run]`.
- Stockage des PDF : `var/storage/certifications/` (hors webroot). Un PDF manquant est régénéré au téléchargement.
