<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

/** Modèle de fichier pour l'import du personnel : en-têtes + 2 lignes d'exemple FICTIVES (à remplacer, jamais de vraies données). */
class ModeleImportPersonnel implements FromArray
{
    public const ENTETES = [
        'matricule', 'nom', 'postnom', 'prenom', 'sexe', 'date_naissance', 'telephone', 'email',
        'categorie', 'grade', 'fonction', 'statut', 'date_entree', 'service', 'faculte',
    ];

    public function array(): array
    {
        return [
            self::ENTETES,
            ['', 'Exemple', 'Fictif', 'Premier', 'M', '01/01/1980', '', 'exemple1@exemple.invalid', 'Catégorie (telle que paramétrée)', '', 'Fonction fictive', 'Statut (tel que paramétré)', '01/10/2015', 'Service (tel que paramétré)', ''],
            ['', 'Exemple', 'Fictive', 'Seconde', 'F', '02/02/1985', '', '', 'Catégorie (telle que paramétrée)', '', '', '', '01/10/2018', '', 'Faculté (telle que paramétrée)'],
        ];
    }
}
