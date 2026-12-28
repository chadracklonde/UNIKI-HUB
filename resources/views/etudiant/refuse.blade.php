@extends('etudiant.layout')
@section('titre', 'Accès refusé')
@section('contenu')
<div class="carte">
    <h1>Accès refusé</h1>
    <p>Cet espace est réservé aux étudiants. Votre compte n'y a pas accès.</p>
    <form method="post" action="{{ route('etudiant.deconnexion') }}">@csrf<button class="bouton" type="submit">Se déconnecter</button></form>
</div>
@endsection
