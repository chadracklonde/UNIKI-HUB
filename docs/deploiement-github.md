# Déploiement automatique depuis GitHub vers LWS

Adresse visée : **https://hub.univ-kindu.ac.cd**

Le workflow `.github/workflows/deploy-lws.yml` envoie sur LWS une version de `main` dont les tests sont verts (SQLite et MySQL). Il ne se lance **que sur demande** (Actions → « Déploiement LWS » → Run workflow), jamais automatiquement. Aucun identifiant n'est dans le dépôt : ils se saisissent dans les **Secrets** GitHub, par Chadrack ou le Service Numérique, jamais dans une conversation.

## 1. Préparer LWS (une seule fois)

1. Créer le sous-domaine `hub.univ-kindu.ac.cd` dans le panneau LWS, avec un certificat HTTPS actif. Sur LWS, la racine d'un sous-domaine est **fixée** (`htdocs/hub.univ-kindu.ac.cd`) et ne se change pas : on y met un **lien symbolique relatif** vers le dossier `public` de l'application, qui reste hors du web, dans `/home/uniki-hub` (`cd ~/htdocs && mv hub.univ-kindu.ac.cd hub.univ-kindu.ac.cd.attente && ln -s ../home/uniki-hub/public hub.univ-kindu.ac.cd`). Le lien se crée une seule fois ; les déploiements ne le touchent pas. Le `.htaccess` de `public` contient `RewriteBase /`, nécessaire avec ce lien (sans lui, le serveur répond « 500 » : boucle de redirections).
2. Choisir PHP 8.3 ou plus pour ce sous-domaine (extensions : `mbstring`, `intl`, `gd`, `zip`, `pdo_mysql`, `xml`, `fileinfo`, `openssl`). Réglages `upload_max_filesize` et `post_max_size` à 6 Mo au moins.
3. Créer la base MySQL et noter nom, utilisateur et mot de passe **hors du dépôt**.
4. **Première installation à la main** (le `.env` n'est jamais envoyé par GitHub) : créer le dossier, y mettre une première version du code, puis sur le serveur : `cp .env.example .env`, `php artisan key:generate`, renseigner le `.env` (voir plus bas), `php artisan migrate --force`, `php artisan db:seed --force`, `php artisan make:filament-user` (puis rôle `super_admin`), `php artisan storage:link`. Détails dans `docs/deploiement-lws.md`.

`.env` de production, valeurs principales :

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://hub.univ-kindu.ac.cd
SESSION_SECURE_COOKIE=true
DB_CONNECTION=mysql
DB_HOST=…   DB_DATABASE=…   DB_USERNAME=…   DB_PASSWORD=…
```

Le courrier (mot de passe oublié) se règle dans le même fichier : voir `docs/deploiement-lws.md`, section « Courrier ».

## 2. Saisir les Secrets dans GitHub

Dépôt → Settings → Secrets and variables → Actions → New repository secret. Pour limiter le risque, créer aussi l'environnement **production** (Settings → Environments) et y demander l'approbation de Chadrack avant chaque envoi.

### Méthode SSH (recommandée)

| Secret | Contenu |
|---|---|
| `LWS_SSH_HOTE` | `univ-kindu.ac.cd` (serveur SSH indiqué par LWS) |
| `LWS_SSH_UTILISATEUR` | identifiant SSH du compte |
| `LWS_SSH_PORT` | `22` |
| `LWS_SSH_CLE_PRIVEE` | clé privée **dédiée à ce déploiement** (voir plus bas) |
| `LWS_SSH_HOTES_CONNUS` | empreinte du serveur (résultat de `ssh-keyscan -p PORT HOTE`) |
| `LWS_CHEMIN` | `/home/uniki-hub` (chemin **vu depuis la connexion SSH** : le compte est cloisonné ; `~` y vaut la racine du compte, en lecture seule, et seuls `home`, `htdocs` et `tmp` sont modifiables) |
| `LWS_PHP` | inutile : `php` suffit (PHP 8.5 en ligne de commande sur ce compte) |

Créer la clé sur un ordinateur de confiance : `ssh-keygen -t ed25519 -f lws_deploiement -C "deploiement-github"`. Ajouter la partie **publique** (`.pub`) dans le panneau LWS (page « Accès SSH » → « Ajouter une clé SSH »), **sans phrase secrète** pour cette clé de déploiement, coller la partie **privée** dans le secret, puis supprimer le fichier local. Ne jamais réutiliser la clé personnelle de quelqu'un.

### Méthode FTP (si LWS n'offre pas le SSH)

| Secret | Contenu |
|---|---|
| `LWS_FTP_HOTE` | serveur FTP indiqué par LWS |
| `LWS_FTP_UTILISATEUR` | identifiant FTP |
| `LWS_FTP_MOT_DE_PASSE` | mot de passe FTP |
| `LWS_FTP_CHEMIN` | dossier distant de l'application |

Le FTP exige une connexion chiffrée (FTPS) avec certificat vérifié. Il **ne lance ni migrations ni caches** : après un envoi qui contient des migrations, il faut les exécuter autrement (outil de LWS, ou accès SSH ponctuel), sinon l'application peut tomber en erreur. C'est pourquoi le SSH est préféré.

## 3. Lancer un déploiement

Actions → « Déploiement LWS » → Run workflow, sur la branche `main`. Choisir la méthode, puis :

- **Lancer les migrations** : coché par défaut. **Sauvegarder la base avant** (export depuis le panneau LWS).
- **Relancer le seeder** : décoché par défaut ; à cocher après une mise à jour qui ajoute des rôles ou des réglages.

Le workflow vérifie que les tests du commit sont verts, installe les dépendances sans outils de développement, envoie les fichiers en laissant intacts `.env`, `storage/` (reçus, journaux) et les caches, met le site en maintenance, migre, reconstruit les caches, puis remet le site en ligne.

## 4. Ce que le déploiement ne touche jamais

`.env`, `storage/` (reçus et fichiers privés), `database/*.sqlite`, `public/storage`. Ces éléments restent sur le serveur et doivent figurer dans les sauvegardes.

## 5. En cas de problème

- Le site reste en maintenance : se connecter en SSH et lancer `php artisan up`.
- Revenir en arrière : relancer le workflow depuis un commit antérieur n'est pas prévu ; restaurer la sauvegarde de la base, puis redéployer la version voulue de `main`.
- Journal de l'application : `storage/logs/laravel.log` sur le serveur.

## Limites connues

- Le workflow n'a pas encore été exécuté contre le vrai serveur LWS : le premier envoi est un essai, à faire avec Chadrack présent.
- L'envoi utilise `rsync` : à vérifier une fois sur le serveur (`command -v rsync`). S'il est absent, le workflow s'arrête avec un message clair ; il faudra alors passer à `tar` sur SSH.
- Les dépendances sont installées avec PHP 8.3 sur GitHub ; si LWS utilise une autre version, vérifier un premier démarrage.
- Pas de retour arrière automatique.
