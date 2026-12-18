<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Lista de usuarios que tienen asignado un rol. */
class RoleUsersExport implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(private string $rol, private Collection $usuarios) {}

    public function title(): string
    {
        return substr('Usuarios ' . $this->rol, 0, 31);
    }

    public function headings(): array
    {
        return ['#', 'Nombre', 'Apellido Paterno', 'Apellido Materno', 'Correo', 'Celular', 'Estatus'];
    }

    public function array(): array
    {
        return $this->usuarios->values()->map(fn($u, $i) => [
            $i + 1,
            $u->name,
            $u->apellido_paterno,
            $u->apellido_materno,
            $u->email,
            $u->celular,
            $u->active ? 'Activo' : 'Inactivo',
        ])->toArray();
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF343A40']]],
        ];
    }
}
