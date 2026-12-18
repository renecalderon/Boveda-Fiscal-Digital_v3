<?php

namespace Database\Seeders;

use App\Models\Sucursal;
use Illuminate\Database\Seeder;

class SucursalSeeder extends Seeder
{
    public function run()
    {

        Sucursal::create([
            'nombre' => 'AUDI SATELITE',
            'direccion' => 'Periférico Blvd. Manuel Ávila Camacho 3039, San Andrés Atenco, Tlalnepantla de Baz, Estado de México, C.P. 54040',
            'pagina' => 'https://alden.mx/audi-satelite/',
            'telefono' => '55 9148 49134',
            'empresa_id' =>  '5',
            'marca_id' =>  '1',
            'active' => true
        ]);

        Sucursal::create([
            'nombre' => 'BAIC OAXACA',
            'direccion' => 'Av. Eduardo Mata s/n Col. Trinidad de las Huertas, Oaxaca, Oaxaca. C.P. 68080',
            'pagina' => 'https://alden.mx/baic-oaxaca/',
            'telefono' => '951 511 9910',
            'empresa_id' =>  '18',
            'marca_id' =>  '2',
            'active' => true
        ]);

        Sucursal::create([
            'nombre' => 'CHANGAN OAXACA',
            'direccion' => 'Avenida Universidad 1322, Exhacienda Candiani, 71233 Santa Cruz Xoxocotlán, Oax.',
            'pagina' => 'https://alden.mx/changan-oaxaca/',
            'telefono' => '951 350 0623',
            'empresa_id' =>  '40',
            'marca_id' =>  '3',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'CHANGAN PEDREGAL',
            'direccion' => 'Anillo, Periférico Sur 4258 A, Jardines del Pedregal de San Ángel, Coyoacán, 04500 Ciudad de México, CDMX',
            'pagina' => 'https://alden.mx/changan-pedregal/',
            'telefono' => '55 8974 0750',
            'empresa_id' =>  '40',
            'marca_id' =>  '3',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'CHIREY LOMAS VERDES',
            'direccion' => 'Blvd. Manuel Ávila Camacho 620, San Bartolo Naucalpan, Naucalpan de Juárez, Estado de México, C.P. 53000',
            'pagina' => 'https://alden.mx/chirey-lomas/',
            'telefono' => '55 4608 4284',
            'empresa_id' =>  '6',
            'marca_id' =>  '4',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'HONDA SANTA CLARA',
            'direccion' => 'Av. Vía Morelos 439, Santa Clara Coatitla, Ecatepec de Morelos, Estado de México, C.P. 55540',
            'pagina' => 'https://alden.mx/honda-sc/',
            'telefono' => '55 5699 0666',
            'empresa_id' =>  '24',
            'marca_id' =>  '5',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'HYUNDAI LOMAS VERDES',
            'direccion' => 'Blvd. Manuel Ávila Camacho No. 610, Col. San Bartolo Naucalpan Centro, Naucalpan, Edo. Méx. C.P. 53000',
            'pagina' => 'https://hyundaidistribuidor.com.mx/lomas-verdes',
            'telefono' => '55 2629 2629',
            'empresa_id' =>  '16',
            'marca_id' =>  '6',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'HYUNDAI PEDREGAL',
            'direccion' => 'Anillo Periférico Sur No. 4258, Jardines del Pedregal de San Ángel, Ciudad de México. C.P. 4500',
            'pagina' => 'https://hyundaidistribuidor.com.mx/pedregal',
            'telefono' => '55 5927 5957',
            'empresa_id' =>  '20',
            'marca_id' =>  '6',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'KIA SATELITE',
            'direccion' => 'Blvd. Manuel Ávila Camacho No. 3039, Col. San Andrés Atenco, Tlalnepantla, EdoMex. C.P. 54040',
            'pagina' => 'https://alden.mx/kia-satelite/',
            'telefono' => '55 9148 49134',
            'empresa_id' =>  '12',
            'marca_id' =>  '7',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'ISUZU NORTE',
            'direccion' => 'Av Gustavo Baz Prada #3321, Centro Industrial Tlalnepantla, Tlalnepantla, Estado de México, C.P. 54030',
            'pagina' => 'https://alden.mx/isuzu-norte/',
            'telefono' => '55 5899 8073',
            'empresa_id' =>  '1',
            'marca_id' =>  '8',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'ISUZU VALLEJO',
            'direccion' => 'Eje Central Lázaro Cárdenas 1057, Nueva Industrial Vallejo, Gustavo A. Madero, Ciudad de México, C.P. 07700',
            'pagina' => 'https://alden.mx/isuzu-vallejo/',
            'telefono' => '55 5719 3200',
            'empresa_id' =>  '1',
            'marca_id' =>  '8',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'LEXUS POLANCO',
            'direccion' => 'Av. Presidente Masaryk, 207, Polanco V Sección, Miguel Hidalgo, C.P. 11560. Ciudad de México.',
            'pagina' => 'https://alden.mx/lexus-polanco/',
            'telefono' => '56 4186 1229',
            'empresa_id' =>  '21',
            'marca_id' =>  '9',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA ACAPULCO',
            'direccion' => 'Blvd. de las Naciones 979, Granjas del Marqués, Acapulco de Juárez, Guerrero, C.P. 39890',
            'pagina' => 'https://alden.mx/mazda-acapulco/',
            'telefono' => '744 286 7435',
            'empresa_id' =>  '2',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA CHURUBUSCO',
            'direccion' => 'Centeno 727, Colonia Granjas México, Alcaldía Iztacalco, Ciudad de México, C.P. 08400',
            'pagina' => 'https://alden.mx/mazdach/',
            'telefono' => '55 5803 5100',
            'empresa_id' =>  '34',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA OAXACA',
            'direccion' => 'Av. Eduardo Mata s/n , Trinidad de las Huertas, Oaxaca de Juárez, Oaxaca, C.P. 68120',
            'pagina' => 'https://alden.mx/mazda-oaxaca/',
            'telefono' => '951 501 0454',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA PUEBLA',
            'direccion' => 'Blvd. Vía Atlixcayotl 5508 Int. A, Ampliación Reforma, Puebla, Puebla, C.P. 72160',
            'pagina' => 'https://alden.mx/mazda-puebla/',
            'telefono' => '222 273 4330',
            'empresa_id' =>  '8', // CAMBIAR EMPRESA
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA SALINA CRUZ',
            'direccion' => 'Carretera Transismica Km 8 , Granadillo, Salina Cruz, Oaxaca, C.P. 70613',
            'pagina' => 'https://alden.mx/mazda-sc/',
            'telefono' => '971 725 1180',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA SERDAN',
            'direccion' => 'Blvd. Hermanos Serdán 202, Real del Monte, Puebla de Zaragoza, Puebla, C.P. 72060',
            'pagina' => 'https://alden.mx/mazda-serdan/',
            'telefono' => '222 230 4882',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA TLAXCALA',
            'direccion' => 'Carr México-Veracruz km 114, El Carmen, 90450 Santa Úrsula Zimatepec, Tlax.',
            'pagina' => 'https://alden.mx/mazda-tlaxcala/',
            'telefono' => '241 418 1466',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA LOS FUERTES',
            'direccion' => 'Calz. Ignacio Zaragoza 178, Arboledas Secc Fuentes, 72240 Heroica Puebla de Zaragoza, Pue.',
            'pagina' => 'https://alden.mx/mazda-losfuertes/',
            'telefono' => '222 689 6900',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA SATELITE',
            'direccion' => 'Boulevard Manuel Ávila Camacho 3039, San Andrés Atenco, Tlalnepantla de Baz, Estado de México, C.P. 54040',
            'pagina' => 'https://alden.mx/toyota-satelite/',
            'telefono' => '55 5321 0550',
            'empresa_id' =>  '23',
            'marca_id' =>  '11',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MOTORNATION OAXACA',
            'direccion' => 'Av. Eduardo Mata s/n Col. Trinidad de las Huertas, Oaxaca, Oaxaca. C.P. 68080',
            'pagina' => 'https://alden.mx/motornation-oaxaca/',
            'telefono' => '951 511 9910',
            'empresa_id' =>  '18',
            'marca_id' =>  '12',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'GAC ECATEPEC',
            'direccion' => 'Vía Morelos 439, Santa Clara Coatitla, 55310 Ecatepec de Morelos, Edo de Mex',
            'pagina' => 'https://alden.mx/aldyxa/',
            'telefono' => '55 5438 6091',
            'empresa_id' =>  '18',
            'marca_id' =>  '14',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'ALDYXA VW',
            'direccion' => 'Calzada Vallejo 1042, Industrial Vallejo, Azcapotzalco, Ciudad de México, C.P. 02300',
            'pagina' => 'https://alden.mx/aldyxa/',
            'telefono' => '55 5078 8800',
            'empresa_id' =>  '18', // CAMBIAR EMPRESA
            'marca_id' =>  '13',
            'active' => true
        ]);

        // Corregir datos de estas agencias
        Sucursal::create([
            'nombre' => 'GAC SANTA CLARA',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '27',
            'marca_id' =>  '14',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA TEHUACAN',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'MAZDA ANGELOPOLIS',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '17',
            'marca_id' =>  '10',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'VW VALLEJO',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '14',
            'marca_id' =>  '13',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'SERVIALDEN TACUBAYA',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '42',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'ALDEN K JUAREZ',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '11',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'ALDEN OM',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '19',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'INMOBILIARIA ISUNZA',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '32',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'DISTRIBUIDORA SATELITE',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '29',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'HOTELERA TOBASE',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '31',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'ALDEN KEKKO',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '10',
            'marca_id' =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TERRENOS Y CONSTRUCCIONES MEX SA DE CV',
            'direccion' => 'Direccion',
            'pagina' => 'https://alden.mx/agencia/',
            'telefono' => '123-456-7890',
            'empresa_id' =>  '43',
            'marca_id' =>  '1',
            'active' => true
        ]);

        
        /*
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD1',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD2',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD3',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD4',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD5',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD6',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD7',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD8',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD9',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD10',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA UNIVERSIDAD11',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '1',
            'marca_id'  =>  '1',
            'active' => true
        ]);
        Sucursal::create([
            'nombre' => 'TOYOTA CUERNAVACA',
            'direccion' => 'Av. Universidad 300',
            'pagina' => 'www.toyotauni.com.mx',
            'telefono' => '55-3000-3300',
            'empresa_id'  =>  '2',
            'marca_id'  =>  '1',
            'active' => false
        ]);
        */
    }
}
