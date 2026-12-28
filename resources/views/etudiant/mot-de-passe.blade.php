@extends('etudiant.layout', ['avecMenu' => ! $obligatoire])
@section('titre', 'Mot de passe')
@section('contenu')
<h1>@if ($obligatoire) Choisissez votre mot de passe @else Changer mon mot de passe @endif</h1>
@if ($obligatoire)
    <p class="alerte">Votre mot de passe est temporaire : choisissez-en un nouveau, que vous seul connaissez, pour continuer.</p>
@endif
<form class="carte" method="post" action="{{ route('etudiant.mot-de-passe.changer') }}" novalidate>
    @csrf
    <div class="champ">
        <label for="mot_de_passe_actuel">{{ $obligatoire ? 'Mot de passe temporaire' : 'Mot de passe actuel' }}</label>
        <input type="password" id="mot_de_passe_actuel" name="mot_de_passe_actuel" autocomplete="current-password" required @error('mot_de_passe_actuel') aria-invalid="true" aria-describedby="e-actuel" @enderror>
        @error('mot_de_passe_actuel')<div class="msg" id="e-actuel">{{ $message }}</div>@enderror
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
@if ($obligatoire)
<form method="post" action="{{ route('etudiant.deconnexion') }}">@csrf<button class="bouton" type="submit">Se déconnecter</button></form>
@endif
@endsection
