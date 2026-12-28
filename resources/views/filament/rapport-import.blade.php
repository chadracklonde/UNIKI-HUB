<div class="space-y-2 text-sm">
    <p>Fichier : {{ $import->fichier }}</p>
    @if (filled($import->rapport))
        <ul class="list-disc pl-5">
            @foreach (explode("\n", $import->rapport) as $ligne)
                <li>{{ $ligne }}</li>
            @endforeach
        </ul>
    @else
        <p>Aucun doublon ni aucune erreur.</p>
    @endif
</div>
