<?php

namespace Database\Seeders;

use App\Models\Marca;
use Illuminate\Database\Seeder;

class MarcaSeeder extends Seeder
{
    public function run()
    {
        Marca::create([
            'prefijo' => 'AU',
            'marca' => 'AUDI',
        ]);

        Marca::create([
            'prefijo' => 'BA',
            'marca' => 'BAIC',
        ]);

        Marca::create([
            'prefijo' => 'CN',
            'marca' => 'CHANGAN',
        ]);

        Marca::create([
            'prefijo' => 'CY',
            'marca' => 'CHIREY',
        ]);
        Marca::create([
            'prefijo' => 'HO',
            'marca' => 'HONDA',
        ]);
        Marca::create([
            'prefijo' => 'HY',
            'marca' => 'HYUNDAI',
        ]);
        Marca::create([
            'prefijo' => 'KI',
            'marca' => 'KIA',
        ]);
        Marca::create([
            'prefijo' => 'IS',
            'marca' => 'ISUZU',
        ]);
        Marca::create([
            'prefijo' => 'LE',
            'marca' => 'LEXUS',
        ]);
        Marca::create([
            'prefijo' => 'MA',
            'marca' => 'MAZDA',
        ]);
        Marca::create([
            'prefijo' => 'TO',
            'marca' => 'TOYOTA',
        ]);
        Marca::create([
            'prefijo' => 'MO',
            'marca' => 'MOTORNATION',
        ]);
        Marca::create([
            'prefijo' => 'VO',
            'marca' => 'VOLKSWAGEN',
        ]);
        Marca::create([
            'prefijo' => 'GA',
            'marca' => 'GAC',
        ]);
        
        /* Marca::create([
            'prefijo' => 'TO',
            'marca' => 'TOYOTA',
        ]);
        Marca::create([
            'prefijo' => 'LE',
            'marca' => 'LEXUS',
        ]); */
        
    }
}
