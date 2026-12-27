<x-filament-widgets::widget>
    <x-filament::section heading="Chiffres détaillés" :description="'Année : '.($d['annee']?->libelle ?? 'aucune').' · édité le '.$d['genere_le']->format('d/m/Y à H:i')">
        <style>
            .uk-tableaux { overflow-x: auto; }
            .uk-tableaux h2 { font-weight: 600; margin: 1.25rem 0 .4rem; color: #0D1C9E; border-left: 4px solid #FFE600; padding-left: .5rem; }
            .uk-tableaux table.t { width: 100%; border-collapse: collapse; font-size: .85rem; }
            .uk-tableaux th, .uk-tableaux td { padding: .3rem .5rem; text-align: left; border-bottom: 1px solid rgba(128,128,128,.25); white-space: nowrap; }
            .uk-tableaux th { background: #0D1C9E; color: #fff; }
            .uk-tableaux .n { text-align: right; }
            .uk-tableaux tr.total td { font-weight: 600; }
            .uk-tableaux .note { opacity: .75; font-size: .8rem; }
        </style>
        <div class="uk-tableaux">
            @include('exports._tableaux', ['d' => $d])
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
