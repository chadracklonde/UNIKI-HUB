@php
    use App\Models\Etudiant;
    use App\Support\Montant;
    $devise = $d['devise'];
    $m = fn (int $c) => Montant::formater($c, $devise);
    $pct = fn ($t) => $t === null ? '—' : number_format($t, 1, ',', ' ').' %';
    $groupes = $d['personnel']['groupes'];
    $nc = $d['recouvrement']['non_comptabilise'];
@endphp
<h2>Étudiants par faculté et par statut</h2>
<table class="t">
    <tr><th>Faculté</th><th class="n">Total</th>@foreach (Etudiant::STATUTS as $s)<th class="n">{{ $s }}</th>@endforeach</tr>
    @forelse ($d['etudiants']['facultes'] as $f)
        <tr><td>{{ $f['faculte'] }}</td><td class="n">{{ $f['total'] }}</td>@foreach (array_keys(Etudiant::STATUTS) as $s)<td class="n">{{ $f['statuts'][$s] ?? 0 }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ 2 + count(Etudiant::STATUTS) }}">Aucune faculté.</td></tr>
    @endforelse
    <tr class="total"><td>Total</td><td class="n">{{ $d['etudiants']['total'] }}</td>@foreach (array_keys(Etudiant::STATUTS) as $s)<td class="n">{{ $d['etudiants']['statuts'][$s] ?? 0 }}</td>@endforeach</tr>
</table>

<h2>Personnel par catégorie</h2>
<table class="t">
    <tr><th>Catégorie</th><th class="n">Effectif</th></tr>
    @foreach ($d['personnel']['categories'] as $c)<tr><td>{{ $c['libelle'] }}</td><td class="n">{{ $c['effectif'] }}</td></tr>@endforeach
    @foreach ($groupes as $g)<tr class="total"><td>Total {{ mb_strtolower($g['libelle']) }}</td><td class="n">{{ $g['effectif'] }}</td></tr>@endforeach
</table>

@foreach (['par_service' => ['Personnel par service', 'Service'], 'par_faculte' => ['Personnel par faculté de rattachement', 'Faculté'], 'par_statut' => ['Personnel par statut', 'Statut']] as $cle => [$titre, $colonne])
    <h2>{{ $titre }}</h2>
    <table class="t">
        <tr><th>{{ $colonne }}</th>@foreach ($groupes as $g)<th class="n">{{ $g['libelle'] }}</th>@endforeach<th class="n">Total</th></tr>
        @forelse ($d['personnel'][$cle] as $l)
            <tr><td>{{ $l['libelle'] }}</td>@foreach ($groupes as $g)<td class="n">{{ $l['groupes'][$g['cle']] ?? 0 }}</td>@endforeach<td class="n">{{ $l['total'] }}</td></tr>
        @empty
            <tr><td colspan="{{ 2 + count($groupes) }}">Aucune donnée.</td></tr>
        @endforelse
    </table>
@endforeach

<h2>Recouvrement des frais par faculté ({{ $devise }})</h2>
<table class="t">
    <tr><th>Faculté</th><th class="n">Inscrits</th><th class="n">Attendu</th><th class="n">Perçu</th><th class="n">Reste à payer</th><th class="n">Taux</th></tr>
    @foreach ($d['recouvrement']['facultes'] as $f)
        <tr><td>{{ $f['faculte'] }}</td><td class="n">{{ $f['inscrits'] }}</td><td class="n">{{ $m($f['attendu']) }}</td><td class="n">{{ $m($f['paye']) }}</td><td class="n">{{ $m($f['reste']) }}</td><td class="n">{{ $pct($f['taux']) }}</td></tr>
    @endforeach
    @php $t = $d['recouvrement']['total']; @endphp
    <tr class="total"><td>Total</td><td class="n">{{ $t['inscrits'] }}</td><td class="n">{{ $m($t['attendu']) }}</td><td class="n">{{ $m($t['paye']) }}</td><td class="n">{{ $m($t['reste']) }}</td><td class="n">{{ $pct($t['taux']) }}</td></tr>
</table>
<div class="note">Taux = part de l'attendu couverte (les excédents de paiement, {{ $m($t['excedent']) }} au total, ne sont pas comptés).</div>

<h2>Non comptabilisé dans le recouvrement</h2>
<table class="t">
    <tr><td>Paiements en écart</td><td class="n">{{ $nc['ecarts'] }} (dont {{ $nc['ecarts_sans_taux'] }} sans taux de change ; {{ $m($nc['ecarts_montant']) }} convertibles)</td></tr>
    <tr><td>Paiements non rapprochés</td><td class="n">{{ $nc['non_rapproches'] }}</td></tr>
    <tr><td>Paiements rapprochés exclus : taux de change manquant</td><td class="n">{{ $nc['sans_taux'] }}</td></tr>
    <tr><td>Inscriptions dont un frais n'a pas de taux de change</td><td class="n">{{ $nc['frais_sans_taux'] }}</td></tr>
    <tr><td>Paiements rapprochés d'étudiants archivés (non comptés)</td><td class="n">{{ $nc['etudiants_archives'] }}</td></tr>
</table>

<h2>Évolution par année académique</h2>
<table class="t">
    <tr><th>Année</th><th class="n">Étudiants</th><th class="n">Attendu</th><th class="n">Perçu</th><th class="n">Reste</th><th class="n">Taux</th></tr>
    @forelse ($d['evolution'] as $e)
        <tr><td>{{ $e['annee'] }}</td><td class="n">{{ $e['etudiants'] }}</td><td class="n">{{ $m($e['attendu']) }}</td><td class="n">{{ $m($e['paye']) }}</td><td class="n">{{ $m($e['reste']) }}</td><td class="n">{{ $pct($e['taux']) }}</td></tr>
    @empty
        <tr><td colspan="6">Aucune année académique.</td></tr>
    @endforelse
</table>
