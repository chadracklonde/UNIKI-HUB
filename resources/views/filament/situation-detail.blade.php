@php
    use App\Support\Montant;
    $libelles = ['paye' => 'Payée', 'partiel' => 'Partielle', 'impaye' => 'Non payée'];
@endphp
<div class="space-y-4 text-sm">
    @if ($s['incomplet'])
        <p class="text-danger-600">Montant attendu incomplet : {{ implode(' ', $s['alertes']) }}</p>
    @endif
    <table class="w-full text-left">
        <thead>
            <tr><th>Tranche</th><th>Limite</th><th>Montant</th><th>Payé</th><th>Statut</th></tr>
        </thead>
        <tbody>
            @forelse ($s['tranches'] as $t)
                <tr>
                    <td>{{ $t['frais'] }} – n° {{ $t['numero'] }}{{ $t['libelle'] ? ' ('.$t['libelle'].')' : '' }}</td>
                    <td>{{ $t['date_limite']?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ Montant::formater($t['montant']) }}</td>
                    <td>{{ Montant::formater($t['paye']) }}</td>
                    <td>{{ $libelles[$t['statut']] }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Aucun frais défini pour cet auditoire et cette année.</td></tr>
            @endforelse
            @foreach ($s['connexes'] as $c)
                <tr>
                    <td>{{ $c['libelle'] }} (frais connexe)</td>
                    <td>—</td>
                    <td>{{ Montant::formater($c['montant']) }}</td>
                    <td>{{ Montant::formater($c['paye']) }}</td>
                    <td>{{ $libelles[$c['statut']] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($s['excedent'] > 0)
        <p>Excédent perçu : {{ Montant::formater($s['excedent']) }} (information : ce montant est compté dans le total payé)</p>
    @endif
</div>
