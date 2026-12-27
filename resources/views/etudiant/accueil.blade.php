@extends('etudiant.layout', ['avecMenu' => true])
@section('titre', 'Ma fiche')
@section('contenu')
<h1>Bonjour {{ $etudiant->prenom ?: $etudiant->nom }}</h1>

<section class="carte accent" aria-labelledby="t-identite">
    <h2 id="t-identite">Ma fiche</h2>
    <dl class="fiche">
        <dt>Matricule</dt><dd>{{ $etudiant->matricule }}</dd>
        <dt>Nom complet</dt><dd>{{ $etudiant->nom_complet }}</dd>
        <dt>Statut</dt><dd>{{ $statuts[$etudiant->statut] ?? $etudiant->statut }}</dd>
        @if ($etudiant->sexe)<dt>Sexe</dt><dd>{{ \App\Models\Etudiant::SEXES[$etudiant->sexe] ?? $etudiant->sexe }}</dd>@endif
        @if ($etudiant->date_naissance)<dt>Date de naissance</dt><dd>{{ $etudiant->date_naissance->format('d/m/Y') }}</dd>@endif
        @if ($etudiant->lieu_naissance)<dt>Lieu de naissance</dt><dd>{{ $etudiant->lieu_naissance }}</dd>@endif
        @if ($etudiant->province_origine)<dt>Province d'origine</dt><dd>{{ $etudiant->province_origine }}</dd>@endif
        @if ($etudiant->telephone)<dt>Téléphone</dt><dd>{{ $etudiant->telephone }}</dd>@endif
        @if ($etudiant->email)<dt>E-mail</dt><dd>{{ $etudiant->email }}</dd>@endif
    </dl>
    <p class="aide">Ces informations sont en lecture seule. Une erreur ? Signalez-la à la scolarité.</p>
</section>

<section class="carte" aria-labelledby="t-actuelle">
    <h2 id="t-actuelle">Mon inscription actuelle</h2>
    @if ($actuelle)
        <dl class="fiche">
            <dt>Année académique</dt><dd>{{ $actuelle->anneeAcademique->libelle }}</dd>
            <dt>Faculté</dt><dd>{{ $actuelle->auditoire->faculte->nom }} ({{ $actuelle->auditoire->faculte->sigle }})</dd>
            @if ($actuelle->auditoire->departement)<dt>Département</dt><dd>{{ $actuelle->auditoire->departement->nom }}</dd>@endif
            <dt>Auditoire</dt><dd>{{ $actuelle->auditoire->intitule }}</dd>
            <dt>Statut de l'inscription</dt><dd>{{ $statuts[$actuelle->statut] ?? $actuelle->statut }}</dd>
        </dl>
    @else
        <p class="vide">Aucune inscription enregistrée. Contactez la scolarité.</p>
    @endif
</section>

@if ($inscriptions->count() > 1)
<section class="carte" aria-labelledby="t-histo">
    <h2 id="t-histo">Mon parcours</h2>
    <div class="defile">
    <table class="empile">
        <thead><tr><th scope="col">Année</th><th scope="col">Faculté</th><th scope="col">Auditoire</th><th scope="col">Statut</th></tr></thead>
        <tbody>
        @foreach ($inscriptions as $i)
            <tr><td data-label="Année">{{ $i->anneeAcademique->libelle }}</td><td data-label="Faculté">{{ $i->auditoire->faculte->sigle }}</td><td data-label="Auditoire">{{ $i->auditoire->intitule }}</td><td data-label="Statut">{{ $statuts[$i->statut] ?? $i->statut }}</td></tr>
        @endforeach
        </tbody>
    </table>
    </div>
</section>
@endif
@endsection
