<?php

namespace App\Exports;

use App\Models\Personnel;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/** Liste du personnel (matricule, nom, catégorie, statut, fonction, rattachement) : le périmètre est fixé par la requête reçue. */
class ExportPersonnel implements FromQuery, WithHeadings, WithMapping
{
    public function __construct(private Builder $requete) {}

    public function query(): Builder
    {
        return $this->requete->with(['categorie', 'statut', 'service', 'faculte'])->orderBy('nom')->orderBy('postnom');
    }

    public function headings(): array
    {
        return ['Matricule', 'Nom', 'Postnom', 'Prénom', 'Sexe', 'Catégorie', 'Groupe', 'Grade', 'Fonction', 'Statut', 'Date d\'entrée', 'Service', 'Faculté'];
    }

    /** @param Personnel $p */
    public function map($p): array
    {
        return \App\Support\CelluleExcel::ligne([
            $p->matricule, $p->nom, $p->postnom, $p->prenom, $p->sexe,
            $p->categorie?->libelle, \App\Models\CategoriePersonnel::GROUPES[$p->categorie?->groupe] ?? $p->categorie?->groupe,
            $p->grade, $p->fonction, $p->statut?->libelle, $p->date_entree?->format('d/m/Y'),
            $p->service?->nom, $p->faculte?->nom,
        ]);
    }
}
