<?php

namespace Tests\Unit;

use App\Support\CelluleExcel;
use PHPUnit\Framework\TestCase;

class CelluleExcelTest extends TestCase
{
    public function test_les_textes_qui_ressemblent_a_une_formule_sont_neutralises(): void
    {
        $this->assertSame("'=1+1", CelluleExcel::neutraliser('=1+1'));
        $this->assertSame("'@SUM(A1)", CelluleExcel::neutraliser('@SUM(A1)'));
        $this->assertSame("'-2", CelluleExcel::neutraliser('-2'));
        $this->assertSame('Exemple', CelluleExcel::neutraliser('Exemple'));
        $this->assertNull(CelluleExcel::neutraliser(null));
        $this->assertSame(12, CelluleExcel::neutraliser(12));
        $this->assertSame('', CelluleExcel::neutraliser(''));
    }
}
