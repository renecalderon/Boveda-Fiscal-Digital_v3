<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Movimiento extends Model
{
    use HasFactory;

    protected $table = 'PagosProveedores';
    protected $connection = 'alden_sqlsrv';
    
    protected $fillable = [
        'RFCEmpresa',
        'NombreEmpresa',
        'RFCProveedor',
        'NombreProveedor',
        'FiscalRegimen',
        'MovimientoCxp',
        'FolioCxp',
        'FechaEmision',
        'Referencia',
        'Estatus',
        'FormaPago',
        'Importe',
        'Impuestos',
        'Retencion',
        'MovimientoTesoreria',
        'TesoreriaFolio',
        'DineroCtaDinero',
        'Situacion',
    ];
}
