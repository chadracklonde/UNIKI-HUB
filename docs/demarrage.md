# Démarrer le projet Laravel + Filament

À faire sur un ordinateur avec PHP 8.2 ou plus, Composer et Git. Remplacer `UNIKI-HUB` par le dossier du dépôt cloné.

```bash
git clone https://github.com/chadracklonde/UNIKI-HUB.git
cd UNIKI-HUB

# Créer Laravel dans un dossier temporaire, puis le fusionner dans le dépôt
composer create-project laravel/laravel ../uniki-hub-app
cp -rn ../uniki-hub-app/. .

# Extensions prévues
composer require filament/filament
composer require spatie/laravel-permission spatie/laravel-activitylog
composer require maatwebsite/excel barryvdh/laravel-dompdf

php artisan filament:install --panels
cp .env.example .env && php artisan key:generate
# Renseigner la base MySQL dans .env (DB_DATABASE, DB_USERNAME, DB_PASSWORD)
php artisan migrate
php artisan make:filament-user
```

Ensuite, pousser le résultat sur GitHub. Les tables à créer sont décrites dans `docs/modele-de-donnees.md`.

## Avant la mise en ligne sur LWS

- Version de PHP sur LWS : 8.5 (confirmé, suffisant). Reste à vérifier l'accès SSH (sinon, installer les dépendances sur l'ordinateur puis envoyer le dossier `vendor` avec le reste).
- Pointer le domaine ou sous-domaine vers le dossier `public` de l'application.
- Ne jamais publier le fichier `.env`.
