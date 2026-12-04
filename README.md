# kintai-bundle-notebook

Bundle officiel **carnet de notes** de Kintai (slug `notebook`) : des notes d'équipe, pour toute l'organisation ou pour
un magasin, épinglables, avec date d'expiration, affichées sur le tableau de bord et sur une page dédiée.

## Fonctionnement

- **Widget** « Notes d'équipe » du tableau de bord : les 5 notes non expirées que l'utilisateur peut lire, épinglées
  d'abord puis les plus récentes.
- **Page** `/extensions/notebook` (menu « Carnet de notes ») : liste complète, publication, modification, suppression,
  épinglage, bascule « afficher les notes expirées ».
- **Lecture** : notes de l'organisation (`store_id` nul) et des magasins du périmètre de `notebook.view`.
- **Publication** : `notebook.create` dans le magasin visé ; une note d'organisation exige `notebook.create` **global**.
- **Modification / suppression** : l'auteur (tant qu'il peut encore écrire dans ce magasin) ou `notebook.manage` sur le
  magasin de la note ; note d'organisation : `notebook.manage` global (« quelque part » ne suffit pas).
- **Épinglage** : `notebook.manage`, mêmes règles de périmètre.
- **Expiration** : on choisit une date ; la note reste visible **jusqu'à la fin de ce jour** dans le fuseau du magasin
  (fuseau de l'application pour une note d'organisation), enregistrée en UTC (`expire_le`). Une date passée est refusée.
  Une note expirée n'est pas supprimée : elle reste dans la page avec la bascule « afficher les notes expirées ».
- Une note hors du périmètre de lecture de l'utilisateur répond 404, comme si elle n'existait pas.
- **Bundle désactivé** : plus de widget ni de routes ; les notes restent en base.

## Permissions

`notebook.view`, `notebook.create`, `notebook.manage`. À l'activation, seul le rôle propriétaire les reçoit : les autres
rôles se règlent dans l'écran des rôles.

## Couplage au noyau

Le bundle n'importe rien de l'application (`App\`), seulement `Kintai\Contract`. Il lit par requêtes les tables du noyau
`users` (`nom`) et `stores` (`nom`, `fuseau`, `actif`, `deleted_at`). Le périmètre exact des permissions (le middleware
`permission:` ne dit que « détenue quelque part ») vient du service `DroitsMagasin` du contrat, révision 6 : un
périmètre nul = rôle global. Contrat : `contrat` 1, `contrat_revision` 6.

## Limites connues (reprises de l'ancien bundle, non portées)

- Pas de **notification** à la publication (exigerait la révision 4 du contrat : `typesNotification()` et `Notificateur`).
- Pas d'**API REST** (`/api/v1/notebook-entries`), pas de fonctionnalité de magasin « notes » activable par magasin,
  pas d'entrée au journal d'activité ni de webhook.
- Un seul widget (l'ancien bundle en avait un pour les gérants, un pour les employés).

## Données

Table `notebook_entries` (migration `notebook_create_tables`) : `author_id`, `store_id` (nul = organisation), `contenu`,
`epingle`, `expire_le` (UTC, nul = n'expire jamais), `created_at`, `updated_at`. Pas de clés étrangères (les tables
`users` et `stores` appartiennent au noyau).

## Tests

```
../kintai-app/vendor/bin/phpunit
```

Les tests s'appuient sur `kintai-app` voisin (ou `KINTAI_APP_PATH`) pour le contrat et Illuminate.

## Analyse statique

PHPStan niveau 6, sans baseline (`phpstan.neon`). Le bundle n'a pas de `vendor` : on utilise le binaire de l'application hôte (larastan inclus). Depuis la racine du bundle :

```
KINTAI_APP_PATH=D:/audri/Xamp/htdocs/kintai-app ../kintai-app/vendor/bin/phpstan analyse -c phpstan.neon --no-progress --memory-limit=1G
```
