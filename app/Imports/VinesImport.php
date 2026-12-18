<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class VinesImport implements WithMultipleSheets
{

    public function sheets(): array
    {
        return [
            //new FirstSheetImport()
            0 => new FirstSheetImport(),
            1 => new SecondSheetImport(),
            1 => new ThirdSheetImport(),
            1 => new FourSheetImport(),
        ];
    }
}
