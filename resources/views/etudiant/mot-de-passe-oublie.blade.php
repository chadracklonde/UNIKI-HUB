@extends('etudiant.layout')
@section('titre', 'Mot de passe oublié')
@section('contenu')
<div class="connexion">
    <h1>Mot de passe oublié</h1>
    <form class="carte" method="post" action="{{ route('etudiant.oublie.envoyer') }}" novalidate>
        @csrf
        <div class="champ">
            <label for="matricule">Matricule <span class="aide">Un lien de réinitialisation sera envoyé à l'adresse e-mail de votre fiche, si elle en a une.</span></label>
            <input type="text" id="matricule" name="matricule" value="{{ old('matricule') }}" autocomplete="username" autocapitalize="off" autocorrect="off" spellcheck="false" required autofocus @error('matricule') aria-invalid="true" aria-describedby="e-matricule" @enderror>
            @error('matricule')<div class="msg" id="e-matricule">{{ $message }}</div>@enderror
        </div>
        <button class="bouton plein" type="submit">Envoyer le lien</button>
    </form>
    <p class="aide">Pas d'e-mail enregistré, ou pas de message reçu ? Rendez-vous à la scolarité : un mot de passe temporaire vous sera remis en main propre.</p>
    <p class="aide"><a href="{{ route('etudiant.connexion') }}">Retour à la connexion</a></p>
</div>
@endsection
