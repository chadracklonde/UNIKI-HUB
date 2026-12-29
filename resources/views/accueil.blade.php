<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0D1C9E">
<title>Uniki Hub – Université de Kindu</title>
<link rel="icon" href="{{ asset('images/logo-universite-de-kindu-192x192.webp') }}" type="image/webp">
<link rel="stylesheet" href="{{ asset('css/etudiant.css') }}?v={{ @filemtime(public_path('css/etudiant.css')) }}">
</head>
<body>
<header class="haut">
    <div class="marque">
        <img src="{{ asset('images/logo-universite-de-kindu.webp') }}" width="44" height="42" alt="Logo de l'Université de Kindu">
        <div class="titre">Uniki Hub<small>Université de Kindu</small></div>
    </div>
</header>
<main id="contenu">
    <section class="carte accent">
        <h1>Bienvenue sur Uniki Hub</h1>
        <p>La plateforme numérique de l'Université de Kindu.</p>
        <p><a class="bouton plein" href="{{ route('etudiant.connexion') }}">Espace étudiant</a></p>
        <p><a class="bouton plein" href="{{ url('/admin') }}">Administration (personnel autorisé)</a></p>
    </section>
</main>
<footer class="pied">Uniki Hub – Université de Kindu · Un problème ? Contactez la scolarité.</footer>
</body>
</html>
