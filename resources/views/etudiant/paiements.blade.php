@extends('etudiant.layout', ['avecMenu' => true])
@section('titre', 'Paiements et reçus')
@section('contenu')
<h1>Paiements et reçus</h1>

<section class="carte accent" aria-labelledby="t-paiements">
    <h2 id="t-paiements">Mes paiements enregistrés</h2>
    @if ($paiements->isEmpty())
        <p class="vide">Aucun paiement enregistré pour le moment. Un paiement apparaît ici une fois vérifié par le service de contrôle.</p>
    @else
    <div class="defile">
    <table class="empile">
        <thead><tr><th scope="col">Date</th><th scope="col">Année</th><th scope="col" class="n">Montant</th><th scope="col">Référence</th><th scope="col">Reçu officiel</th></tr></thead>
        <tbody>
        @foreach ($paiements as $ligne)
            @php $p = $ligne['paiement']; @endphp
            <tr>
                <td data-label="Date">{{ $p->date_paiement->format('d/m/Y') }}</td>
                <td data-label="Année">{{ $p->anneeAcademique?->libelle }}</td>
                <td class="n" data-label="Montant"><span>{{ number_format((float) $p->montant, 2, ',', ' ') }}&nbsp;{{ $p->devise }}@if ($ligne['usd'] !== null)<br><small>soit {{ \App\Support\Montant::formater($ligne['usd'], $devise) }}</small>@endif</span></td>
                <td data-label="Référence">{{ $p->reference_banque ?: '—' }}</td>
                <td data-label="Reçu officiel"><a class="lien-bouton" href="{{ route('etudiant.recu-officiel', $p->id) }}">Télécharger (PDF)<span class="sr-only"> n° {{ $ligne['numero'] }}</span></a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</section>

<section class="carte" aria-labelledby="t-recus">
    <h2 id="t-recus">Mes reçus déposés</h2>
    @if ($recus->isEmpty())
        <p class="vide">Vous n'avez déposé aucun reçu.</p>
    @else
    <div class="defile">
    <table class="empile">
        <thead><tr><th scope="col">Déposé le</th><th scope="col">Référence</th><th scope="col" class="n">Montant déclaré</th><th scope="col">Statut</th><th scope="col">Fichier</th></tr></thead>
        <tbody>
        @foreach ($recus as $r)
            <tr>
                <td data-label="Déposé le">{{ $r->created_at->format('d/m/Y') }}</td>
                <td data-label="Référence">{{ $r->reference ?: '—' }}</td>
                <td class="n" data-label="Montant déclaré">@if ($r->montant_declare !== null){{ number_format((float) $r->montant_declare, 2, ',', ' ') }} {{ $r->devise_declaree }}@else — @endif</td>
                <td data-label="Statut"><span>
                    <span class="badge {{ ['en_attente' => 'attente', 'valide' => 'ok', 'rejete' => 'non'][$r->statut] ?? 'neutre' }}">{{ $statuts[$r->statut] ?? $r->statut }}</span>
                    @if ($r->statut === 'rejete' && $r->motif_rejet)<br><small>Motif : {{ $r->motif_rejet }}</small>@endif
                </span></td>
                <td data-label="Fichier">@if ($r->fichier)<a href="{{ route('recus.fichier', $r->id) }}">Voir</a>@else — @endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
    <p style="margin-top:1rem"><a class="bouton" href="{{ route('etudiant.deposer') }}">Déposer un reçu</a></p>
</section>
@endsection
