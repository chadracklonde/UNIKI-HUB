<?php

namespace App\Exports;

use App\Support\CelluleExcel;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Une feuille de chiffres agrégés. Les libellés (noms de facultés, de services…) sont neutralisés contre les formules. */
class FeuilleTableau implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /**
     * @param  list<string>  $entetes
     * @param  list<array<int, mixed>>  $lignes
     */
    public function __construct(private string $titre, private array $entetes, private array $lignes) {}

    public function array(): array
    {
        return array_map(fn ($l) => CelluleExcel::ligne($l), $this->lignes);
    }

    public function headings(): array
    {
        return $this->entetes;
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $this->titre), 0, 31);
    }
}
