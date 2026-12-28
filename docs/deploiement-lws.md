# Déploiement sur l'hébergement LWS

> Envoi automatique depuis GitHub vers `hub.univ-kindu.ac.cd` : voir `docs/deploiement-github.md`.

Le code vit sur GitHub (branche `main`). On envoie sur LWS une version validée par Chadrack, jamais du code en cours de développement. Aucune donnée réelle ni clé ne passe par GitHub : le fichier `.env` est créé directement sur le serveur.

## À vérifier sur LWS avant le premier envoi

- [ ] Accès SSH disponible sur la formule (sinon, voir « Sans SSH » plus bas).
- [ ] PHP 8.5 sélectionné pour le domaine (confirmé) et extensions actives : `mbstring`, `intl`, `gd`, `zip`, `pdo_mysql`, `xml`, `fileinfo`, `openssl`.
- [ ] Composer disponible (`composer --version`), sinon télécharger `composer.phar` dans le dossier du compte.
- [ ] Une base MySQL créée (nom, utilisateur, mot de passe notés hors du dépôt).
- [ ] Un sous-domaine prévu (ex. `hub.univ-kindu.ac.cd`) pointant vers le dossier `public` de l'application, et un certificat HTTPS actif.
- [ ] Sauvegarde automatique de la base et copie hors site prévues (exigence de sécurité du cahier des charges).

## Avec SSH (méthode recommandée)

Première installation, dans un dossier hors du dossier public du site (ex. `~/uniki-hub`) :

```bash
git clone https://github.com/chadracklonde/UNIKI-HUB.git ~/uniki-hub
cd ~/uniki-hub
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
# Renseigner dans .env : APP_ENV=production, APP_DEBUG=false, APP_URL, DB_CONNECTION=mysql,
# DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan migrate --force
php artisan db:seed --force      # rôles, devises USD/CDF, réglages vides
php artisan make:filament-user   # premier compte, puis lui donner le rôle super_admin
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Le domaine doit pointer vers `~/uniki-hub/public`. Si LWS impose un dossier public fixe, y placer le contenu de `public/` et adapter les chemins dans `index.php` (à faire avec le Service Numérique).

Mise à jour ensuite :

```bash
cd ~/uniki-hub
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## Sans SSH

1. Sur un ordinateur : cloner le dépôt, lancer `composer install --no-dev --optimize-autoloader`.
2. Envoyer par FTP tout le dossier, `vendor` compris, **sans** `.env`, `.git` ni `database/database.sqlite`.
3. Créer `.env` sur le serveur, puis exécuter les migrations (outil de LWS, ou commande temporaire) ; plus laborieux à chaque mise à jour.

## Espace étudiant (M4)

- Dans `.env` de production : `SESSION_SECURE_COOKIE=true` (cookie de session limité au HTTPS) et `SESSION_LIFETIME` à ajuster si besoin (120 minutes par défaut).
- Dépôt de reçus : réglages PHP `upload_max_filesize` et `post_max_size` à 6 Mo au moins (la limite applicative est de 5 Mo) ; extension `fileinfo` obligatoire, `gd` (et `exif`) recommandées pour réduire les photos.
- Relancer `php artisan db:seed --force` après la mise à jour (crée le réglage `recu_officiel_prefixe`, valeur « UNIKI- », seulement s'il est absent ; ne modifie aucun réglage existant), puis `php artisan migrate --force`.
- Le dossier `storage/app/private` (reçus déposés) doit être inclus dans les sauvegardes et ne jamais être sous `public/`.

## Règles

- Ne jamais publier `.env`, clés, exports ou reçus réels.
- Tester d'abord sur MySQL (les tests automatiques GitHub le font) avant chaque envoi.
- Garder une copie de la base avant chaque migration en production.

## Précisions pour l'envoi sur LWS

- **Polices :** le dossier `public/fonts/plus-jakarta-sans/` (environ 86 Ko) fait partie du dépôt. Avec `git clone` il arrive tout seul ; avec un envoi FTP, il doit être envoyé avec le reste de `public/`, sinon le panneau retombe sur la police du système.
- **Aucune tâche planifiée ni file d'attente :** le code n'utilise ni tâche planifiée (cron) ni travail en arrière-plan (queue worker). Il n'y a donc rien à configurer côté LWS à ce sujet. Les réglages `QUEUE_CONNECTION=database` et `SESSION_DRIVER=database` de `.env.example` ne demandent que les tables créées par `php artisan migrate`.
- **Fichiers privés :** les reçus déposés et les fichiers d'import sont sur le disque privé (`storage/app`), jamais dans `public/`. Ce dossier doit être accessible en écriture par PHP et ne doit pas être servi par le serveur web.
- **Premiers comptes :** après `make:filament-user`, attribuer le rôle `super_admin` à ce compte. Les comptes des étudiants se créent ensuite un par un depuis leur fiche (ou avec `php artisan etudiants:compte MATRICULE`), jamais en masse.
- **Avant l'ouverture aux utilisateurs :** vérifier dans Réglages le préfixe des reçus officiels (« UNIKI- » par défaut) ; les matricules (étudiants, personnel) sont saisis à la main : ne renseigner aucun format de matricule (réglage facultatif, laissé vide), créer les statuts du personnel, puis saisir facultés, départements, auditoires, années, frais et taux de change.


## Courrier (mot de passe oublié des étudiants)

Le lien de « mot de passe oublié » est envoyé par e-mail (envoi immédiat, sans file d'attente). Dans le `.env` **du serveur** (jamais dans le dépôt), renseigner la boîte d'envoi créée dans le panneau LWS (e-mail de l'Université) :

```
MAIL_MAILER=smtp
MAIL_HOST=<serveur SMTP indiqué par LWS>
MAIL_PORT=<port, par exemple 465 (SSL) ou 587 (TLS)>
MAIL_SCHEME=smtps            # smtps pour le port 465 ; vide (null) pour 587 avec STARTTLS
MAIL_USERNAME=<adresse e-mail complète de la boîte>
MAIL_PASSWORD=<mot de passe de la boîte>
MAIL_FROM_ADDRESS=<la même adresse>
MAIL_FROM_NAME="Uniki Hub"
```

- Les valeurs exactes (serveur, port, chiffrement) sont celles que donne LWS pour la boîte : à vérifier dans leur documentation ; rien de secret n'est écrit ici ni dans `.env.example`.
- Après modification du `.env` : `php artisan config:clear` (ou `config:cache` si la configuration est mise en cache).
- **Essai** : demander un lien pour un matricule fictif dont la fiche porte une adresse e-mail à vous, vérifier la réception (et les courriers indésirables). En cas d'échec, l'erreur est écrite dans `storage/logs/laravel.log` (sans le jeton) ; l'étudiant voit toujours le même message.
- `MAIL_MAILER=log` (valeur de développement) écrit les e-mails, **liens compris**, dans les journaux : à ne pas laisser en production.
- Une adresse d'expédition rattachée au domaine de l'Université (SPF/DKIM chez LWS) limite le classement en indésirables.
