<?php

namespace App\Exports;

use App\Helpers\EmitidaMapper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class FacturasEmitidasExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    protected $datos;
    protected array $relDocs;
    protected array $aplicMap;
    protected array $origenMap;
    protected array $pagoMap;
    protected array $ncMap;
    protected int $rowNum = 0;

    public function __construct($datos, array $relDocs = [], array $aplicMap = [], array $origenMap = [], array $pagoMap = [], array $ncMap = [])
    {
        $this->datos      = $datos;
        $this->relDocs    = $relDocs;
        $this->aplicMap   = $aplicMap;
        $this->origenMap  = $origenMap;
        $this->pagoMap    = $pagoMap;
        $this->ncMap      = $ncMap;
    }

    public function collection()
    {
        return $this->datos;
    }

    public function headings(): array
    {
        return EmitidaMapper::headings();
    }

    public function map($factura): array
    {
        return EmitidaMapper::toRow($factura, ++$this->rowNum, $this->relDocs, $this->aplicMap, $this->origenMap, $this->pagoMap, $this->ncMap);
    }
}
