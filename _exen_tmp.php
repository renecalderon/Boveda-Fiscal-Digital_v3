<?php
require '/var/www/vendor/autoload.php';
$app = require '/var/www/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\ClaveVehicular;
use App\Services\DeterminacionImpuestosService;

$svc = $app->make(DeterminacionImpuestosService::class);
$ref = new ReflectionMethod($svc,'clasificarVehiculo'); $ref->setAccessible(true);

// comp con una clave vehicular dada (serie NM = Nuevos para ACA090512JI4)
function comp($clave){ return ['@serie'=>'NM','@fecha'=>'2026-05-10T10:00:00','@folio'=>'1','@subtotal'=>500000,
  'cfdi:conceptos'=>['cfdi:concepto'=>['@descripcion'=>'X','cfdi:complementoconcepto'=>['ventavehiculos:ventavehiculos'=>['@clavevehicular'=>$clave,'@niv'=>'VINTEST']]]]]; }

// Toma una clave de cada propulsión del catálogo
$casos = [];
foreach (['GASOLINA','DIESEL','HEV','PHEV','EV','FCEV'] as $t) {
    $c = ClaveVehicular::where('tipo_propulsion',$t)->value('clave_vehicular');
    if ($c) $casos[$t] = $c;
}
// Además la clave real de Marbra (gasolina) 0591707
$casos['GASOLINA (real Marbra)'] = '0591707';

echo "Esperado: GASOLINA/DIESEL -> ISAN>0 | HEV/PHEV/EV/FCEV -> ISAN 0 (exentos)\n";
foreach ($casos as $lbl=>$clave) {
    $prop = ClaveVehicular::where('clave_vehicular',$clave)->value('tipo_propulsion');
    [$cat,$isan] = $ref->invoke($svc,'ACA090512JI4',comp($clave),'Factura PPD',500000.0);
    printf("  %-22s clave=%s prop=%-9s -> ISAN=%.2f\n", $lbl, $clave, $prop, $isan);
}

// Impacto real: ¿cuántas facturas de vehículo de Marbra 2026 caen en propulsión exenta?
$svc2 = $app->make(DeterminacionImpuestosService::class);
$det = $svc2->detalle('ACA090512JI4', 2026, 5);
$veh = array_filter($det['isr'], fn($f)=>in_array($f['categoria'],['Factura PUE','Factura PPD'],true));
echo "\nMarbra mayo 2026: ".count($veh)." facturas de vehículo; con ISAN>0: ".count(array_filter($veh,fn($f)=>$f['isan']>0)).", con ISAN 0: ".count(array_filter($veh,fn($f)=>$f['isan']==0))."\n";
