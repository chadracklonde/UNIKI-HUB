@php
    use App\Models\Etudiant;
    use App\Support\Montant;
    $devise = $d['devise'];
    $m = fn (int $c) => Montant::formater($c, $devise);
    $pct = fn ($t) => $t === null ? '—' : number_format($t, 1, ',', ' ').' %';
    $groupes = $d['personnel']['groupes'];
    $nc = $d['recouvrement']['non_comptabilise'];
    $logo = is_file(public_path('images/logo-universite-de-kindu-192x192.webp'))
        ? 'data:image/webp;base64,'.base64_encode(file_get_contents(public_path('images/logo-universite-de-kindu-192x192.webp'))) : null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Tableau de bord du Comité</title>
<style>
    @page { margin: 28px 32px 40px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
    .entete { border-bottom: 4px solid #FFE600; padding-bottom: 8px; margin-bottom: 14px; }
    .entete table { width: 100%; border-collapse: collapse; }
    .entete td { vertical-align: middle; padding: 0; }
    h1 { font-size: 17px; color: #0D1C9E; margin: 0 0 2px 0; }
    .sous-titre { color: #4b5563; font-size: 10px; }
    h2 { font-size: 12px; color: #0D1C9E; border-left: 4px solid #FFE600; padding-left: 6px; margin: 16px 0 6px 0; }
    table.t { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    table.t th { background: #0D1C9E; color: #ffffff; text-align: left; padding: 4px 6px; font-size: 9px; }
    table.t td { padding: 3px 6px; border-bottom: 1px solid #e5e7eb; }
    table.t tr.total td { font-weight: bold; background: #eef0ff; }
    .n { text-align: right; }
    .cartes td { width: 25%; border: 1px solid #dfe3ff; padding: 6px 8px; background: #f7f8ff; }
    .cartes .v { font-size: 15px; font-weight: bold; color: #0D1C9E; }
    .cartes .l { font-size: 8.5px; color: #4b5563; }
    .note { color: #4b5563; font-size: 8.5px; margin-top: 4px; }
    .pied { position: fixed; bottom: -24px; left: 0; right: 0; text-align: center; font-size: 8px; color: #6b7280; }
</style>
</head>
<body>
<div class="pied">Uniki Hub – Université de Kindu – chiffres agrégés, document interne du Comité de gestion</div>

<div class="entete">
    <table><tr>
        @if ($logo)<td style="width: 60px;"><img src="{{ $logo }}" style="width: 52px; height: 52px;" alt="Logo"></td>@endif
        <td>
            <h1>Université de Kindu – Tableau de bord du Comité</h1>
            <div class="sous-titre">Année académique : <strong>{{ $d['annee']?->libelle ?? 'aucune année' }}</strong> · Édité le {{ $d['genere_le']->format('d/m/Y à H:i') }}</div>
        </td>
    </tr></table>
</div>

<table class="cartes" style="width:100%; border-collapse: separate; border-spacing: 4px;"><tr>
    <td><div class="v">{{ number_format($d['etudiants']['total'], 0, ',', ' ') }}</div><div class="l">Étudiants inscrits</div></td>
    @foreach ($groupes as $g)
        <td><div class="v">{{ number_format($g['effectif'], 0, ',', ' ') }}</div><div class="l">Personnel {{ mb_strtolower($g['libelle']) }}</div></td>
    @endforeach
    <td><div class="v">{{ $pct($d['recouvrement']['total']['taux']) }}</div><div class="l">Taux de recouvrement</div></td>
</tr></table>

@include('exports._tableaux', ['d' => $d])
</body>
</html>
