<?php

namespace Database\Seeders;

use App\Models\Empresa;
use Illuminate\Database\Seeder;

class EmpresaSeeder extends Seeder
{
    public function run()
    {
        Empresa::create([
            'rfc' => 'ATO0108161E1',
            'razonsocial' => 'AUTOMOTRIZ TOY SA DE CV',
            'email_administrativo' => 'administrativo@toyotaguerrero.com.mx',
            'codigo_empresa' => '57037',
        ]);

        Empresa::create([
            'rfc' => 'LUN200519T29',
            'razonsocial' => 'LEX UNIVERSIDAD SA DE CV',
            'email_administrativo' => 'administrativo@lexuniversidad.com.mx',
            'codigo_empresa' => '57038',
        ]);
    }
}
