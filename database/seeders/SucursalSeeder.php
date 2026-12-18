<?php

namespace Database\Seeders;

use App\Models\Sucursal;
use Illuminate\Database\Seeder;

class SucursalSeeder extends Seeder
{
    public function run()
    {

        Sucursal::create([
            'nombre' => 'TOYOTA GUERRERO',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotaguerrero.com.mx',
            'telefono' => '744-435-1414',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '11',
            'active' => true
        ]);

        Sucursal::create([
            'nombre' => 'LEXUS UNIVERSIDAD',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.lexuniversidad.com.mx',
            'telefono' => '744-435-1414',
            'empresa_id'  =>  '2',
            'marca_id'  =>  '9',
            'active' => true
        ]);

    }
}
