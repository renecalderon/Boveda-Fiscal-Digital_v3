<?php

namespace Database\Seeders;

use App\Models\Empresa;
use Illuminate\Database\Seeder;

class EmpresaSeeder extends Seeder
{
    public function run()
    {
        $i = 0;

        Empresa::create([
            'rfc' => 'ACA050902F69',
            'razonsocial' => 'ALDEN CAMIONES SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ACA090512JI4',
            'razonsocial' => 'AUTOMOTRIZ MARBRA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ACC081015HA3',
            'razonsocial' => 'ALDEN COLLISION CENTER SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ACT981214G77',
            'razonsocial' => 'ALDEN CONCESIONARIA TACUBAYA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AGE070914UM3',
            'razonsocial' => 'ALDEN GERMANIA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AGQ941107EP3',
            'razonsocial' => 'ALDEN ATRACCION AUTOMOTRIZ SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AII9103207S2',
            'razonsocial' => 'ALDEN INMOBILIARIA IRAPUATO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AJA010507PD9',
            'razonsocial' => 'AUTOMOTRIZ JALBRA SA  DE  CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AJU780520B35',
            'razonsocial' => 'ALDEN JUAREZ SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AKE010925LV8',
            'razonsocial' => 'ALDEN KEKKO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AKJ150703PH6',
            'razonsocial' => 'ALDEN K JUAREZ SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AKS141209PC0',
            'razonsocial' => 'ALDEN K SATELITE SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ALD9410184T8',
            'razonsocial' => 'ALDEN SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ALD990920PR7',
            'razonsocial' => 'ALDYXA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ALP200525PG7',
            'razonsocial' => 'ALDEN L POLANCO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ANA131119IQ6',
            'razonsocial' => 'ALDEN NAUCALPAN SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AOA0807098Z7',
            'razonsocial' => 'AUTOMOTRIZ ALBRA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AOA190509840',
            'razonsocial' => 'ALDEN OAXACA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AOM230331SZ8',
            'razonsocial' => 'ALDEN OM SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'APE140424QP3',
            'razonsocial' => 'ALDEN PEDREGAL SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'APO211206MB4',
            'razonsocial' => 'ALDEN POLANCO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ARO161214DB3',
            'razonsocial' => 'ALDEN ROILION SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ASA020131VB9',
            'razonsocial' => 'ALDEN SATELITE S DE RL DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ASC070212LR9',
            'razonsocial' => 'ALDEN SANTA CLARA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ASI910320LU0',
            'razonsocial' => 'ALDEN SERVICIO IRAPUATO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'ATL940127V46',
            'razonsocial' => 'ALDEN TLALPAN SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'AVA130201DDA',
            'razonsocial' => 'ALDEN VALLEJO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'CIN970423G11',
            'razonsocial' => 'CHEVAL INTERLOMAS SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'DSA700324JG2',
            'razonsocial' => 'DISTRIBUIDORA SATELITE SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'GTR871012NL9',
            'razonsocial' => 'GRUPO TRESALH SC',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'HTO820316QR3',
            'razonsocial' => 'HOTELERA TOBASE SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'IIS001117GT3',
            'razonsocial' => 'INMOBILIARIA ISUNZA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'LOV900514GA1',
            'razonsocial' => 'LOVEHEMA SC',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'MCU1304122U6',
            'razonsocial' => 'MARBRA CHURUBUSCO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'RDI920327SH5',
            'razonsocial' => 'ROTULACION DINAMICA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'SER011214467',
            'razonsocial' => 'SERVIALDYXA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'SER020312999',
            'razonsocial' => 'SERVISATELITE SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'SER111007730',
            'razonsocial' => 'SERCOMAC SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'SIN001124PU5',
            'razonsocial' => 'SERVICHEVAL INTERLOMAS SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'SIR0011144Q1',
            'razonsocial' => 'SERVIALDEN IRAPUATO SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'SJU901109JW5',
            'razonsocial' => 'SERVIALDEN JUAREZ  SA  DE  CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'STA001114CN0',
            'razonsocial' => 'SERVIALDEN TACUBAYA SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);
        Empresa::create([
            'rfc' => 'TCM830308CT6',
            'razonsocial' => 'TERRENOS Y CONSTRUCCIONES MEX SA DE CV',
            'email_administrativo' => 'administrativo@alden.mx',
            'codigo_empresa' => 'EMP' . str_pad(++$i, 3, '0', STR_PAD_LEFT),
        ]);

        /* Empresa::create([
            'rfc' => 'ATO0108161E1',
            'razonsocial' => 'AUTOMOTRIZ TOY SA DE CV',
        ]);
        Empresa::create([
            'rfc' => 'STA001114CN0',
            'razonsocial' => 'SERVIALDEN TACUBAYA SA DE CV',
        ]); */
    }
}
