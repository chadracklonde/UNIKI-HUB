@extends('etudiant.layout', ['avecMenu' => true])
@section('titre', 'Déposer un reçu')
@section('contenu')
<h1>Déposer un reçu</h1>
<p class="aide">Photographiez ou scannez votre reçu bancaire (photo ou PDF). Le service de contrôle le vérifiera ; vous suivrez son état dans « Paiements et reçus ».</p>

@if ($errors->any())
    <div class="erreur" role="alert">
        <p><strong>Le reçu n'a pas été déposé :</strong></p>
        @foreach ($errors->messages() as $champ => $messages)@foreach ($messages as $message)<p><a href="#{{ $champ }}">{{ $message }}</a></p>@endforeach @endforeach
    </div>
@endif

<form class="carte" method="post" action="{{ route('etudiant.deposer.envoyer') }}" enctype="multipart/form-data" novalidate>
    @csrf
    <fieldset class="champ">
        <legend>Pièce jointe : le reçu <span class="aide">Choisissez l'un des deux moyens ci-dessous, pas les deux. {{ $tailleMaxMo }} Mo au plus.</span></legend>
        <div class="champ">
            <label for="photo">Prendre une photo</label>
            <input type="file" id="photo" name="photo" accept="image/*" capture="environment" aria-describedby="aide-photo" @error('photo') aria-invalid="true" @enderror>
            <div class="aide" id="aide-photo">Sur téléphone, l'appareil photo s'ouvre : cadrez le reçu entier, bien lisible. La photo est réduite automatiquement.</div>
        </div>
        <div class="champ">
            <label for="fichier">Choisir un fichier (photo ou PDF)</label>
            <input type="file" id="fichier" name="fichier" accept="image/*,application/pdf" aria-describedby="aide-fichier" @error('fichier') aria-invalid="true" @enderror>
            <div class="aide" id="aide-fichier">Une photo déjà prise, un scan ou un PDF de votre téléphone ou de votre ordinateur.</div>
        </div>
    </fieldset>
    <div class="champ">
        <label for="reference">Référence inscrite sur le reçu</label>
        <input type="text" id="reference" name="reference" value="{{ old('reference') }}" maxlength="80" autocomplete="off" required @error('reference') aria-invalid="true" @enderror>
    </div>
    <div class="deux">
        <div class="champ">
            <label for="montant">Montant du reçu</label>
            <input type="text" inputmode="decimal" id="montant" name="montant" value="{{ old('montant') }}" autocomplete="off" required @error('montant') aria-invalid="true" @enderror>
        </div>
        <div class="champ">
            <label for="devise">Devise</label>
            <select id="devise" name="devise" required @error('devise') aria-invalid="true" @enderror>
                @foreach ($devises as $code)<option value="{{ $code }}" @selected(old('devise') === $code)>{{ $code }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="champ">
        <label for="date_recu">Date du reçu</label>
        <input type="date" id="date_recu" name="date_recu" value="{{ old('date_recu') }}" max="{{ now()->toDateString() }}" required @error('date_recu') aria-invalid="true" @enderror>
    </div>
    <div class="champ">
        <label for="frais">Frais concerné <span class="aide">Facultatif : si vous ne savez pas, laissez « Je ne sais pas ».</span></label>
        <select id="frais" name="frais" @error('frais') aria-invalid="true" @enderror>
            <option value="">Je ne sais pas / plusieurs frais</option>
            @foreach ($optionsFrais as $valeur => $libelle)<option value="{{ $valeur }}" @selected(old('frais') === $valeur)>{{ $libelle }}</option>@endforeach
        </select>
    </div>
    <button class="bouton plein" type="submit">Envoyer le reçu</button>
</form>
@endsection
