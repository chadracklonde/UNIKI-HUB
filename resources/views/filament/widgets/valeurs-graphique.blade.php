<table class="fi-sr-only">
    <thead><tr><th></th>@foreach ($colonnes as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($lignes as $libelle => $valeurs)
        <tr><th>{{ $libelle }}</th>@foreach ($valeurs as $v)<td>{{ $v }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
