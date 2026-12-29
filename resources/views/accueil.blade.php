<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0D1C9E">
<title>Uniki Hub – Université de Kindu</title>
<meta name="description" content="Uniki Hub, la plateforme numérique de l'Université de Kindu : fiche étudiant, frais académiques et reçus.">
<link rel="icon" href="{{ asset('images/logo-universite-de-kindu-192x192.webp') }}" type="image/webp">
<link rel="stylesheet" href="{{ asset('css/accueil.css') }}?v={{ @filemtime(public_path('css/accueil.css')) }}">
</head>
<body>
<a class="saut" href="#contenu">Aller au contenu</a>
<header class="haut">
    <div class="conteneur">
        <div class="marque">
            <img src="{{ asset('images/logo-universite-de-kindu.webp') }}" width="44" height="42" alt="Logo de l'Université de Kindu">
            <div>Uniki Hub<small>Université de Kindu</small></div>
        </div>
        <nav aria-label="Accès rapides">
            <a href="{{ route('etudiant.connexion') }}">Espace étudiant</a>
            <a class="admin" href="{{ url('/admin') }}">Administration</a>
            <a class="site" href="{{ config('uniki.site_universite') }}" rel="noopener noreferrer">Site de l'Université</a>
        </nav>
    </div>
</header>

<main id="contenu">
    <section class="vedette">
        <img src="{{ asset('images/campus-universite-de-kindu.webp') }}" width="1600" height="1200" fetchpriority="high" alt="Bâtiment de l'Université de Kindu au crépuscule, éclairé, avec des étudiants rassemblés devant l'entrée">
        <div class="voile"></div>
        <div class="conteneur">
            <div class="texte">
                <p class="etiquette">Service Numérique</p>
                <h1>Uniki Hub</h1>
                <p class="accroche">La plateforme numérique de l'Université de Kindu : votre fiche, vos frais académiques et vos reçus, au même endroit.</p>
                <div class="actions">
                    <a class="bouton jaune" href="{{ route('etudiant.connexion') }}">Espace étudiant</a>
                    <a class="bouton contour" href="{{ url('/admin') }}">Administration (personnel autorisé)</a>
                </div>
            </div>
        </div>
    </section>

    <section class="conteneur section">
        <p class="surtitre">À quoi sert Uniki Hub ?</p>
        <h2>Un seul outil pour suivre la vie administrative et financière de l'Université</h2>
        <p class="intro">Uniki Hub remplace les fichiers dispersés par une base unique, tenue à jour par les services de l'Université. Chacun y accède selon son rôle.</p>
        <div class="cartes">
            <article class="carte">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0D1C9E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 2.7 3 6 3s6-1.5 6-3v-5"/></svg>
                <h3>Pour les étudiants</h3>
                <p>Consultez votre fiche et votre situation financière : ce qui est payé et ce qu'il reste à payer. Retrouvez vos paiements, téléchargez vos reçus officiels et déposez le justificatif d'un paiement, en photo ou en PDF.</p>
            </article>
            <article class="carte">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0D1C9E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 5.5a3.2 3.2 0 010 5.8M18 14.3c2.2.6 3.5 2.4 3.5 5.2"/></svg>
                <h3>Scolarité et personnel</h3>
                <p>Inscrivez les étudiants dans leur faculté, leur département et leur auditoire, importez les listes par fichier et gérez le personnel selon sa catégorie. Les comptes des étudiants se créent depuis leur fiche.</p>
            </article>
            <article class="carte">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0D1C9E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 9.5v.01M17.5 14.5v.01"/></svg>
                <h3>Frais académiques</h3>
                <p>Les frais, tranches et frais connexes sont paramétrés par auditoire dans l'application, en dollars ou en francs congolais, au taux de l'époque. Les paiements sont enregistrés avec leur preuve, et chaque année garde ses montants d'origine.</p>
            </article>
            <article class="carte">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0D1C9E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
                <h3>Pilotage</h3>
                <p>Un tableau de bord donne aux responsables la vue d'ensemble : effectifs, sommes encaissées et reste à recouvrer, par faculté et par année académique.</p>
            </article>
        </div>
    </section>

    <section class="conteneur section suite">
        <p class="surtitre">Comment accéder à votre espace</p>
        <h2>Trois étapes, depuis votre téléphone</h2>
        <div class="etapes">
            <div class="etape">
                <div class="num" aria-hidden="true">1</div>
                <h3>Obtenez votre compte</h3>
                <p>Votre compte est créé par la scolarité ou par le Service Numérique, à partir de votre fiche d'étudiant.</p>
            </div>
            <div class="etape">
                <div class="num" aria-hidden="true">2</div>
                <h3>Connectez-vous</h3>
                <p>Ouvrez l'espace étudiant avec vos identifiants. Mot de passe oublié ? Une demande par e-mail suffit, si votre fiche contient une adresse.</p>
            </div>
            <div class="etape">
                <div class="num" aria-hidden="true">3</div>
                <h3>Consultez et déposez</h3>
                <p>Suivez votre situation, téléchargez vos reçus et envoyez la preuve de votre paiement, sans vous déplacer.</p>
            </div>
        </div>
    </section>

    <section class="confiance">
        <div class="conteneur">
            <h2>Vos données restent protégées</h2>
            <div class="points">
                <div class="point"><h3>Un accès selon le rôle</h3><p>Chaque utilisateur ne voit que ce que son rôle autorise. Un étudiant ne voit que ses propres données.</p></div>
                <div class="point"><h3>Un journal de chaque action</h3><p>Toute modification est enregistrée : qui a fait quoi, et quand. Les mots de passe sont chiffrés.</p></div>
                <div class="point"><h3>Léger et accessible</h3><p>Des pages simples, pensées pour le téléphone et les connexions limitées.</p></div>
            </div>
        </div>
    </section>
</main>

<footer class="pied">
    <div class="conteneur">
        <span>Uniki Hub – Université de Kindu · Service Numérique</span>
        <span><a href="{{ config('uniki.site_universite') }}" rel="noopener noreferrer">Retour au site de l'Université de Kindu</a> · Un problème de connexion ? Contactez la scolarité.</span>
    </div>
</footer>
</body>
</html>
