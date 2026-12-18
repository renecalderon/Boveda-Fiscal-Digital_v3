<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class AnalisisEmitidasExport implements FromArray, WithTitle, WithHeadings, ShouldAutoSize
{
    public function __construct(
        private string $categoria,
        private string $rfc,
        private string $fi,
        private string $ff,
        private array  $rows
    ) {}

    public function title(): string
    {
        return mb_substr($this->categoria, 0, 31);
    }

    public function headings(): array
    {
        return [
            '#',
            'Tipo',
            'Metodo',
            'F.Pago',
            'Fecha Factura',
            'Fecha Timbrado',
            'SerieFolio',
            'VIN Principal',
            'C.Vehicular',
            'VIN a Cuenta',
            'Año',
            'M.Adquisicion',
            'M.Enajenacion',
            'Valor',
            'AMDA',
            'Folio Fiscal',
            'T.Relacion',
            'CFDI Relacionado',
            'F.CFDI Relacionado',
            'Total CFDI Relacionado',
            'IVA A. CFDI Relacionado',
            'Metodo CFDI Rel',
            'Edo.CFDI Relacionado',
            'Categoria Relacionado',
            'R.Fiscal Emisor',
            'Emisor',
            'Emisor RFC',
            'CP Emisor',
            'Receptor',
            'Receptor RFC',
            'CP Receptor',
            'R.Fiscal Receptor',
            'Concepto',
            'Moneda',
            'TipoCambio',
            'Total Original',
            'Subtotal',
            '% IVA',
            'IVA',
            'Desc',
            'Total',
            'T.I.Ret',
            'ISR Ret',
            'IVA Ret',
            '% IVA Ret',
            'T.I.Traslado',
            'IVA Traslado',
            'IVA Tasa',
            'Uso',
            'Estado CFDI',
            'F.Cancel',
            'Mes Cancelacion',
            'Año Cancelacion',
            'Categoria',
            'UUID A.Anticipo',
            'F.A.Anticipo',
            'Total A.Anticipo',
            'Metodo A.Anticipo',
            'Edo.A.Anticipo',
            'Cat.A.Anticipo',
            'UUID Origen',
            'F.Origen',
            'Total Origen',
            'Metodo Origen',
            'Edo Origen',
            'Cat Origen',
            'UUID Pago',
            'F.Pago Doc',
            'Total Pago',
            'Metodo Pago',
            'Edo Pago',
            'Cat Pago',
            'UUID NC',
            'F.NC',
            'Total NC',
            'Metodo NC',
            'Edo NC',
            'Cat NC',
            'Saldo',
            'Diferencia Aplicacion Anticipo',
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }
}
