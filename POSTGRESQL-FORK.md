# Kimai 2 avec PostgreSQL (branche `postgres` du fork)

Cette branche est la dernière version stable de Kimai 2 avec, par-dessus, les étapes de la prise en charge de PostgreSQL proposées pour Kimai 3 (kimai/kimai#6370), adaptées à la v2.
Elle sert à utiliser PostgreSQL dès maintenant, en attendant la version officielle.
**Elle n'est pas maintenue par l'équipe Kimai** : gardez des sauvegardes et lisez la partie « Ce qui se passera avec les migrations officielles ».

Historique de la branche, du plus ancien au plus récent :

1. le tag de release Kimai (par exemple `2.74.0`) ;
2. un commit par étape PostgreSQL (« Validate entity IDs in routes » … « Run the test suite on PostgreSQL in CI ») ;
3. un dernier commit propre au fork : ce fichier, l'image Docker, le déclenchement de la CI sur la branche et l'envoi de la couverture de code réservé à kimai/kimai (il échoue sans jeton Codecov).

## Image Docker

Le workflow [`docker-postgres.yaml`](.github/workflows/docker-postgres.yaml) publie les images sur GHCR. Il tourne à la demande (onglet Actions, « Run workflow ») et chaque lundi, pour récupérer les correctifs de sécurité des images de base.

| Tag | Contenu |
|---|---|
| `ghcr.io/fouteox/kimai:latest`, `:apache` | Apache + PHP, dernière construction |
| `ghcr.io/fouteox/kimai:2.74.0`, `:2.74.0-apache` | Apache + PHP, figé sur une version de Kimai |
| `ghcr.io/fouteox/kimai:fpm`, `:2.74.0-fpm` | PHP-FPM seul (à placer derrière nginx) |
| `ghcr.io/fouteox/kimai:lsio`, `:2.74.0-lsio` | Même format que l'image linuxserver.io (voir plus bas) |

Images pour `linux/amd64` et `linux/arm64`. Pour la production, utilisez un tag de version (`2.74.0-apache`) plutôt que `latest`, et changez-le volontairement après avoir lu la procédure de mise à jour.

Si la release Kimai a changé depuis la dernière reconstruction de la branche, le workflow affiche un avertissement dans le résumé du run.

L'image s'utilise comme l'image officielle `kimai/kimai2`, seul `DATABASE_URL` change :

```
DATABASE_URL=postgresql://kimai:MOT_DE_PASSE@postgres:5432/kimai?serverVersion=18&charset=utf8
```

### Variante au format linuxserver.io

Les tags `lsio` reprennent l'image [linuxserver/kimai](https://github.com/linuxserver/docker-kimai) : même image de base (Alpine, nginx, PHP-FPM, s6), même script de démarrage (fichiers dans `.docker/lsio/root`, licence GPL-3.0), volume `/config`, `PUID` / `PGID`, ports 80 / 443.
Deux différences : l'extension `pdo_pgsql` est installée, et le code vient de cette branche au lieu de la release officielle.
L'attente de la base au démarrage utilise le port 5432 par défaut pour une URL `postgresql://`.
Pour passer de `lscr.io/linuxserver/kimai` à cette image, il suffit de changer l'image et `DATABASE_URL` ; le volume `/config` (avec `local.yaml`) reste le même.
Après un rebase, comparez `.docker/lsio` avec le dépôt linuxserver/docker-kimai pour reprendre leurs éventuelles corrections.

Prérequis du serveur : PostgreSQL 18 ou plus, compilé avec ICU (c'est le cas des images Docker officielles `postgres` et de CloudNativePG).
Au démarrage, le conteneur lance `kimai:install` : sur une base vide, il crée le schéma, la collation `kimai_unicode_ci` et marque les anciennes migrations comme exécutées ; sur une base existante, il exécute les nouvelles migrations.

## Migrer les données depuis MariaDB / MySQL

Testé avec [pgloader](https://pgloader.io/) 3.6 (le Kimai de test : 15 558 lignes dans 33 tables, contenu identique ligne par ligne après import, accents et emoji compris).

Principe : Kimai crée lui-même le schéma PostgreSQL, puis pgloader copie **seulement les données**. On ne laisse pas pgloader créer les tables, sinon on perdrait les types, collations et index que Kimai attend.

1. **Même version des deux côtés.** Mettez d'abord votre Kimai MariaDB à la version de l'image PostgreSQL (par exemple 2.74.0), pour que les deux schémas soient identiques. Installez les mêmes plugins des deux côtés.
2. **Sauvegarde et arrêt.** Arrêtez Kimai (plus aucune écriture), puis sauvegardez MariaDB : `mariadb-dump --single-transaction kimai > kimai-mariadb.sql`.
3. **Schéma PostgreSQL.** Créez une base vide et démarrez une fois l'image PostgreSQL dessus (ou lancez `bin/console kimai:install -n`). Si `ADMINMAIL` est défini, l'utilisateur admin créé sera remplacé par vos données à l'étape suivante.
4. **Arrêtez à nouveau Kimai**, puis lancez pgloader avec ce fichier `kimai.load` :

   ```
   LOAD DATABASE
       FROM mysql://kimai:MOT_DE_PASSE@mariadb:3306/kimai
       INTO postgresql://postgres:MOT_DE_PASSE@postgres:5432/kimai

   WITH data only, truncate, disable triggers, no foreign keys, reset sequences, workers = 4, concurrency = 1

   EXCLUDING TABLE NAMES MATCHING 'migration_versions', 'kimai2_sessions'

   ALTER SCHEMA 'kimai' RENAME TO 'public';
   ```

   - `data only, truncate` : garde le schéma créé par Kimai et vide les tables avant de copier.
   - `disable triggers` : désactive les clés étrangères pendant la copie, l'ordre des tables n'a plus d'importance. Il faut un compte superutilisateur PostgreSQL (`postgres`), pas le compte de l'application.
   - `no foreign keys` : sans cette option, pgloader recrée les clés étrangères de MySQL à la place de celles de Kimai.
   - `reset sequences` : les nouveaux ID continuent après le plus grand ID importé.
   - `ALTER SCHEMA … RENAME TO 'public'` : pgloader écrit sinon dans un schéma nommé comme la base MySQL. Remplacez `kimai` par le nom de votre base MariaDB.
   - `migration_versions` est exclue (Kimai l'a déjà remplie), `kimai2_sessions` aussi (il suffira de se reconnecter).

   Les nombreux avertissements « is casted to type … which is not the same as … » sont normaux : pgloader garde les types de la table PostgreSQL.

   pgloader est dans les paquets Debian / Ubuntu (`apt install pgloader`) et en image Docker (`ghcr.io/dimitri/pgloader`). Dans k3s, le plus simple est un `Job` ponctuel avec cette image et le fichier en `ConfigMap`.

5. **Vérification** (dans le conteneur Kimai) :

   ```
   bin/console doctrine:schema:validate
   bin/console doctrine:migrations:up-to-date
   ```

   Comparez aussi quelques comptages entre les deux bases, par exemple `SELECT COUNT(*) FROM kimai2_timesheet;`.
6. Redémarrez Kimai sur PostgreSQL. Gardez la base MariaDB et son dump tant que vous n'êtes pas sûr de vous.

## Sauvegardes

Avant chaque changement d'image : `pg_dump -Fc -d kimai -f kimai-$(date +%F).dump`.
Restauration dans une base vide : `pg_restore -d kimai --no-owner kimai-AAAA-MM-JJ.dump`.

Les migrations de Kimai ne sont pas transactionnelles : si l'une échoue au démarrage, la base peut rester à moitié migrée. La seule réparation sûre est de restaurer la sauvegarde.

## Mettre la branche à jour pour une nouvelle release Kimai 2

À faire à chaque release v2 (le workflow Docker prévient quand une nouvelle release existe).

```bash
git remote add upstream https://github.com/kimai/kimai.git   # une seule fois
git fetch upstream --tags
git switch postgres
OLD=$(git describe --tags --abbrev=0)     # ex. 2.74.0, le tag de base actuel
NEW=2.75.0                                # la nouvelle release
git tag backup/postgres-$OLD              # point de retour
git rebase $NEW
```

- Les commits déjà présents dans la release (même contenu) sont retirés automatiquement par le rebase.
- S'il y a un conflit : résolvez-le dans l'esprit du commit (par exemple une nouvelle route avec un ID reçoit `requirements: ['id' => Identifier::ROUTE_REQUIREMENT]`), puis `git add` et `git rebase --continue`.
- Après le rebase, cherchez les nouvelles routes avec un ID sans contrôle, elles n'entrent pas en conflit :

  ```bash
  git grep -n "#\[Route(.*{" -- src | grep -v ROUTE_REQUIREMENT
  ```

- **Vérifiez les nouvelles migrations**, c'est le point le plus important :

  ```bash
  git diff --name-only $OLD $NEW -- migrations/
  git diff $OLD $NEW -- migrations/ | grep -nE '`|addSql|IFNULL|ENGINE|AUTO_INCREMENT|ON UPDATE CURRENT_TIMESTAMP'
  ```

  Une migration écrite avec l'API Schema (`$schema->getTable()`, `addColumn()`) fonctionne telle quelle. Une migration avec du SQL MySQL (accents graves, fonctions MySQL) échouera sur PostgreSQL : ajoutez avant le commit du fork un commit « Make migration VersionXXXX portable » qui la réécrit en SQL standard ou avec l'API Schema, en gardant exactement le même effet sur MySQL.

- Poussez (`git push --force-with-lease origin postgres`). La CI du fork lance les tests MySQL et PostgreSQL 18 / 19 sur la branche. Attendez qu'elle soit verte.
- Lancez le workflow Docker (« Run workflow »), qui publie aussi le tag `NEW-apache`.
- **Testez la mise à jour sur une copie** avant la production : restaurez la dernière sauvegarde dans une base `kimai_test`, démarrez la nouvelle image dessus et vérifiez qu'elle démarre (les migrations tournent au démarrage).
- Si quelque chose tourne mal : `git reset --hard backup/postgres-$OLD` et repoussez.

## Ce qui se passera avec les migrations officielles

**Les nouvelles migrations de Kimai 2.** Elles s'exécutent sur PostgreSQL comme sur MySQL. Celles qui contiennent du SQL MySQL échouent : c'est pour cela qu'il faut vérifier chaque release (voir plus haut) et tester sur une copie. Le démarrage du conteneur échoue alors avant que Kimai ne serve des pages.

**La prise en charge officielle de PostgreSQL (Kimai 3).** Elle n'existe pas encore. Si elle reprend ce travail, la création du schéma sera la même (le schéma vient du mapping des entités, sans migrations MySQL). Mais des différences sont probables, et la version officielle ne saura pas les corriger toute seule :

- Kimai 3 utilise DBAL 4, qui crée les ID en colonnes `IDENTITY`, alors que cette branche (DBAL 3) crée des colonnes `SERIAL`. Les deux fonctionnent, mais le schéma ne sera pas reconnu comme identique.
- Le nom de la collation, les types de colonnes ou les index pourront changer pendant la revue officielle.

Le chemin sûr ce jour-là : installer la version officielle sur une base PostgreSQL vide, puis y recopier les données (`pg_dump --data-only` depuis votre base actuelle, ou à nouveau pgloader depuis votre dump MariaDB), et vérifier avec `doctrine:schema:validate`.
C'est la raison pour laquelle il faut garder des sauvegardes et pouvoir réimporter les données.
