<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0D1C9E">
<title>@yield('titre', 'Espace étudiant') – Uniki Hub</title>
<link rel="icon" href="{{ asset('images/logo-universite-de-kindu-192x192.webp') }}" type="image/webp">
<link rel="stylesheet" href="{{ asset('css/etudiant.css') }}?v={{ @filemtime(public_path('css/etudiant.css')) }}">
</head>
<body>
<a class="saut" href="#contenu">Aller au contenu</a>
<header class="haut">
    <div class="barre">
        <div class="marque">
            <img src="{{ asset('images/logo-universite-de-kindu.webp') }}" width="44" height="42" alt="Logo de l'Université de Kindu">
            <div class="titre">Uniki Hub<small>Université de Kindu – Espace étudiant</small></div>
        </div>
        <nav class="liens-haut" aria-label="Retour à l'accueil et au site de l'Université">
            <a href="{{ route('accueil') }}">Accueil de la plateforme</a>
            <a href="{{ config('uniki.site_universite') }}" rel="noopener noreferrer">Site de l'Université</a>
        </nav>
    </div>
</header>
@if (! empty($avecMenu))
<nav class="menu" aria-label="Navigation de l'espace étudiant">
    <ul>
        @php $liens = ['etudiant.accueil' => 'Ma fiche', 'etudiant.situation' => 'Situation financière', 'etudiant.paiements' => 'Paiements et reçus', 'etudiant.deposer' => 'Déposer un reçu']; @endphp
        @foreach ($liens as $route => $libelle)
            <li><a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $libelle }}</a></li>
        @endforeach
        <li class="droite"><a href="{{ route('etudiant.mot-de-passe') }}" @if (request()->routeIs('etudiant.mot-de-passe')) aria-current="page" @endif>Mot de passe</a></li>
        <li>
            <form method="post" action="{{ route('etudiant.deconnexion') }}">@csrf<button type="submit">Se déconnecter</button></form>
        </li>
    </ul>
</nav>
@endif
<main id="contenu">
    @if (session('info'))<p class="info" role="status">{{ session('info') }}</p>@endif
    @if (session('erreur'))<p class="erreur" role="alert">{{ session('erreur') }}</p>@endif
    @yield('contenu')
</main>
<footer class="pied">Uniki Hub – Université de Kindu · Un problème ? Contactez la scolarité.</footer>
</body>
</html>
