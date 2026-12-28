@extends('etudiant.layout')
@section('titre', 'Compte non rattaché')
@section('contenu')
<div class="carte">
    <h1>Compte non rattaché à une fiche</h1>
    <p class="alerte">Votre compte n'est lié à aucune fiche d'étudiant. Contactez la scolarité pour le faire rattacher.</p>
    <form method="post" action="{{ route('etudiant.deconnexion') }}">@csrf<button class="bouton" type="submit">Se déconnecter</button></form>
</div>
@endsection
