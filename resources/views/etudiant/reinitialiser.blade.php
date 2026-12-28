@extends('etudiant.layout')
@section('titre', 'Nouveau mot de passe')
@section('contenu')
<div class="connexion">
    <h1>Nouveau mot de passe</h1>
    <form class="carte" method="post" action="{{ route('etudiant.reinitialisation.envoyer', ['token' => $token]) }}" novalidate>
        @csrf
        <div class="champ">
            <label for="matricule">Matricule</label>
            <input type="text" id="matricule" name="matricule" value="{{ old('matricule') }}" autocomplete="username" autocapitalize="off" autocorrect="off" spellcheck="false" required autofocus @error('matricule') aria-invalid="true" aria-describedby="e-matricule" @enderror>
            @error('matricule')<div class="msg" id="e-matricule">{{ $message }}</div>@enderror
        </div>
        <div class="champ">
            <label for="nouveau_mot_de_passe">Nouveau mot de passe <span class="aide">10 caractères au moins, avec des lettres et des chiffres.</span></label>
            <input type="password" id="nouveau_mot_de_passe" name="nouveau_mot_de_passe" autocomplete="new-password" required @error('nouveau_mot_de_passe') aria-invalid="true" aria-describedby="e-nouveau" @enderror>
            @error('nouveau_mot_de_passe')<div class="msg" id="e-nouveau">{{ $message }}</div>@enderror
        </div>
        <div class="champ">
            <label for="nouveau_mot_de_passe_confirmation">Confirmer le nouveau mot de passe</label>
            <input type="password" id="nouveau_mot_de_passe_confirmation" name="nouveau_mot_de_passe_confirmation" autocomplete="new-password" required>
        </div>
        <button class="bouton plein" type="submit">Enregistrer le mot de passe</button>
    </form>
    <p class="aide"><a href="{{ route('etudiant.connexion') }}">Retour à la connexion</a></p>
</div>
@endsection
