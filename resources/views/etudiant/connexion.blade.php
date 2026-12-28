@extends('etudiant.layout')
@section('titre', 'Connexion')
@section('contenu')
<div class="connexion">
    <h1>Connexion</h1>
    <form class="carte" method="post" action="{{ route('etudiant.connexion.envoyer') }}" novalidate>
        @csrf
        <div class="champ">
            <label for="matricule">Matricule</label>
            <input type="text" id="matricule" name="matricule" value="{{ old('matricule') }}" autocomplete="username" autocapitalize="off" autocorrect="off" spellcheck="false" required autofocus @error('matricule') aria-invalid="true" aria-describedby="e-matricule" @enderror>
            @error('matricule')<div class="msg" id="e-matricule">{{ $message }}</div>@enderror
        </div>
        <div class="champ">
            <label for="mot_de_passe">Mot de passe</label>
            <input type="password" id="mot_de_passe" name="mot_de_passe" autocomplete="current-password" required @error('mot_de_passe') aria-invalid="true" aria-describedby="e-mdp" @enderror>
            @error('mot_de_passe')<div class="msg" id="e-mdp">{{ $message }}</div>@enderror
        </div>
        <button class="bouton plein" type="submit">Se connecter</button>
    </form>
    <p class="aide"><a href="{{ route('etudiant.oublie') }}">Mot de passe oublié ?</a></p>
    <p class="aide">Première connexion, ou pas d'e-mail enregistré ? Rendez-vous à la scolarité : un mot de passe temporaire vous sera remis en main propre.</p>
</div>
@endsection
