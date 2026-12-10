# FORMACTIV — Frontend (Vue 3 + Vite + Pinia + Vue Router, TypeScript)

SPA accessible (RGAA) conforme au contrat `../PROJET.md` (§ 6 API, § 8 écrans).

## Démarrage

```bash
npm install
npm run dev          # http://localhost:5173 — proxy /api → http://127.0.0.1:8000 (API Symfony)
npm run dev:mocks    # même SPA avec API simulée en mémoire (VITE_USE_MOCKS=true, fichier .env.mocks)
npm run build        # vue-tsc -b + vite build → dist/
npm run test         # Vitest (store auth, client HTTP, utilitaires, composants)
npm run typecheck    # vue-tsc seul
```

Node ≥ 20.17 (versions épinglées : Vite 6, Vitest 3, TypeScript 5.8 — Vite 7/8 exige Node 20.19+).
Comptes de démonstration : voir `PROJET.md` § 5 (mot de passe `Formactiv2026!`).

## Architecture

| Dossier | Rôle |
|---|---|
| `src/api/` | `client.ts` (fetch, Bearer, `credentials: 'include'`, 1 refresh mutualisé sur 401 puis rejeu, sinon déconnexion), `problem.ts` (erreurs RFC 7807, violations 422), `collection.ts` (lecture `member`/`hydra:member`, `totalItems`/`hydra:totalItems`), `types.ts` |
| `src/stores/` | `auth` (access token **en mémoire uniquement**, restauration de session via le cookie refresh), `notify` (notifications `aria-live`) |
| `src/router/` | routes chargées à la demande, garde par rôle (`meta.roles`), titre de page + focus sur le `h1` à chaque navigation |
| `src/views/` | un écran par route (Connexion, Catalogue, Fiche formation, Fiche session, Mes sessions, Mes attestations, Tableaux de bord par rôle, Saisie des évaluations, Mes données, Gestion des sessions, Salariés, Utilisateurs, Journal d'audit) |
| `src/components/` | `StatusBadge`, `ProblemAlert`, `TabList` (onglets ARIA), `BarChart` (SVG + tableau de données), `KpiCard`, `ProgressBar`, `PaginationNav` |
| `src/mocks/` | API simulée (importée dynamiquement, absente du bundle par défaut) |

## Accessibilité (RGAA)

Lien d'évitement, un seul `h1` par écran, titre de document mis à jour, focus visible (contour jaune),
labels reliés, erreurs reliées par `aria-describedby` + `aria-invalid`, zones `role="alert"` / `aria-live`,
tableaux avec `caption` et `scope`, statuts toujours textuels (pictogramme décoratif + libellé),
graphiques doublés d'un tableau, onglets navigables aux flèches, grille d'évaluation navigable au clavier
(Ctrl + flèches, Entrée), `prefers-reduced-motion` respecté.
Contraste : le turquoise `#0F8B8D` (4,1:1 sur blanc) est réservé aux éléments décoratifs ; textes et
boutons utilisent `#0B6E70` (6:1).

## Éco-conception

Aucune bibliothèque de composants ni police web, une feuille CSS unique (~7,5 ko), découpage par route
(chaque écran est un chunk de 1 à 13 ko), bundle initial ~45 ko gzip.
