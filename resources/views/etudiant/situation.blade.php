@extends('etudiant.layout', ['avecMenu' => true])
@section('titre', 'Situation financière')
@section('contenu')
@php
    $m = fn (int $c) => \App\Support\Montant::formater($c, $devise);
    $libelleStatut = ['paye' => ['Payée', 'ok'], 'partiel' => ['Partielle', 'attente'], 'impaye' => ['À payer', 'non']];
@endphp
<h1>Ma situation financière</h1>
<p class="aide">Tous les montants sont en {{ $devise }}. Seuls les paiements vérifiés par le service de contrôle sont comptés.</p>

@forelse ($annees as $s)
    @php $insc = $s['inscription']; @endphp
    <section class="carte accent" aria-labelledby="annee-{{ $insc->id }}">
        <h2 id="annee-{{ $insc->id }}">Année {{ $insc->anneeAcademique->libelle }} – {{ $insc->auditoire->intitule }} ({{ $insc->auditoire->faculte->sigle }})</h2>

        @foreach ($s['messages'] as $message)
            <p class="alerte" role="status">{{ $message }}</p>
        @endforeach

        <div class="chiffres">
            <div><span class="v">{{ $m($s['attendu']) }}</span><span class="l">Frais de l'année</span></div>
            <div><span class="v">{{ $m($s['paye']) }}</span><span class="l">Déjà payé</span></div>
            <div><span class="v">{{ $m($s['reste']) }}</span><span class="l">Reste à payer</span></div>
            <div><span class="v">{{ $s['tranches_payees'] }} / {{ $s['tranches_total'] }}</span><span class="l">Tranches payées</span></div>
        </div>
        @if ($s['excedent'] > 0)
            <p class="info">Vous avez payé {{ $m($s['excedent']) }} de plus que les frais de l'année. Contactez la scolarité.</p>
        @endif

        @if (count($s['tranches']))
        <div class="defile">
        <table class="empile">
            <caption>Tranches</caption>
            <thead><tr><th scope="col">Tranche</th><th scope="col" class="n">Montant</th><th scope="col" class="n">Payé</th><th scope="col">Date limite</th><th scope="col">État</th></tr></thead>
            <tbody>
            @foreach ($s['tranches'] as $t)
                <tr>
                    <td data-label="Tranche">{{ $t['frais'] }} – tranche {{ $t['numero'] }}@if ($t['libelle']) ({{ $t['libelle'] }})@endif</td>
                    <td class="n" data-label="Montant">{{ $m($t['montant']) }}</td>
                    <td class="n" data-label="Payé">{{ $m($t['paye']) }}</td>
                    <td data-label="Date limite">{{ $t['date_limite'] ? $t['date_limite']->format('d/m/Y') : '—' }}</td>
                    <td data-label="État"><span class="badge {{ $libelleStatut[$t['statut']][1] }}">{{ $libelleStatut[$t['statut']][0] }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif

        @if (count($s['connexes']))
        <div class="defile" style="margin-top:1rem">
        <table class="empile">
            <caption>Frais connexes (payés une seule fois)</caption>
            <thead><tr><th scope="col">Frais</th><th scope="col" class="n">Montant</th><th scope="col" class="n">Payé</th><th scope="col">État</th></tr></thead>
            <tbody>
            @foreach ($s['connexes'] as $c)
                <tr>
                    <td data-label="Frais">{{ $c['libelle'] }}</td>
                    <td class="n" data-label="Montant">{{ $m($c['montant']) }}</td>
                    <td class="n" data-label="Payé">{{ $m($c['paye']) }}</td>
                    <td data-label="État"><span class="badge {{ $libelleStatut[$c['statut']][1] }}">{{ $libelleStatut[$c['statut']][0] }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif

        @if (! count($s['tranches']) && ! count($s['connexes']))
            <p class="vide">Aucun frais n'est encore défini pour cette année et cet auditoire.</p>
        @endif
    </section>
@empty
    <p class="carte vide">Aucune inscription enregistrée : pas de situation financière à afficher. Contactez la scolarité.</p>
@endforelse

<p><a class="bouton" href="{{ route('etudiant.deposer') }}">Déposer un reçu</a></p>
@endsection
