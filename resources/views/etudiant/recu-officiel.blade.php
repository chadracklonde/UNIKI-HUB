@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', ' ');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Reçu officiel {{ $numero }}</title>
<style>
    @page { margin: 24px 28px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1f2937; }
    .entete { border-bottom: 4px solid #FFE600; padding-bottom: 8px; margin-bottom: 14px; }
    .entete table { width: 100%; border-collapse: collapse; }
    .entete td { vertical-align: middle; padding: 0; }
    .univ { font-size: 14px; font-weight: bold; color: #0D1C9E; }
    .sous { font-size: 9px; color: #4b5563; }
    h1 { font-size: 16px; color: #0D1C9E; margin: 6px 0 2px 0; }
    .numero { font-size: 11px; color: #4b5563; margin-bottom: 12px; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { width: 38%; text-align: left; background: #eef0ff; color: #080f58; padding: 5px 7px; border-bottom: 1px solid #ffffff; font-size: 9.5px; }
    table.t td { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; font-weight: bold; }
    .montant { background: #0D1C9E; color: #ffffff; padding: 9px 11px; margin: 14px 0 6px 0; font-size: 14px; border-bottom: 4px solid #FFE600; }
    .note { color: #4b5563; font-size: 8.5px; margin-top: 12px; }
</style>
</head>
<body>
<div class="entete">
    <table><tr>
        @if ($logo)<td style="width: 60px"><img src="{{ $logo }}" width="52" height="52" alt=""></td>@endif
        <td><div class="univ">Université de Kindu</div><div class="sous">Uniki Hub – plateforme numérique</div></td>
    </tr></table>
</div>

<h1>Reçu officiel de paiement</h1>
<div class="numero">N° {{ $numero }} · édité le {{ now()->format('d/m/Y') }}</div>

<table class="t">
    <tr><th>Matricule</th><td>{{ $etudiant->matricule }}</td></tr>
    <tr><th>Nom</th><td>{{ $etudiant->nom_complet }}</td></tr>
    <tr><th>Année académique</th><td>{{ $paiement->anneeAcademique?->libelle ?? '—' }}</td></tr>
    <tr><th>Auditoire</th><td>@if ($inscription){{ $inscription->auditoire->intitule }} ({{ $inscription->auditoire->faculte->sigle }})@else — @endif</td></tr>
    <tr><th>Date du paiement</th><td>{{ $paiement->date_paiement->format('d/m/Y') }}</td></tr>
    <tr><th>Référence du paiement</th><td>{{ $paiement->reference_banque ?: '—' }}</td></tr>
</table>

<div class="montant">Montant payé : {{ $fmt($paiement->montant) }} {{ $paiement->devise }}</div>
@if ($paiement->devise !== $reference)
    <table class="t">
        <tr><th>Devise d'origine</th><td>{{ $paiement->devise }}</td></tr>
        <tr><th>Équivalent en {{ $reference }}</th><td>@if ($usd !== null){{ \App\Support\Montant::formater($usd, $reference) }}@else non disponible @endif</td></tr>
    </table>
@endif

<p class="note">Paiement enregistré et rapproché dans Uniki Hub. Ce document est édité automatiquement ; en cas de doute, adressez-vous à la scolarité de l'Université de Kindu.</p>
</body>
</html>
