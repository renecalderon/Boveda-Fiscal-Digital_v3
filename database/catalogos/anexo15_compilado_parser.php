<?php
/**
 * Parser del Anexo 15 COMPILADO (RMF, DOF 28/12/2025) — sección C, numeral
 * "1. Registradas" (registro acumulado de claves vehiculares). Excluye las
 * subsecciones "a) duplicadas" y "b) erróneas". Misma estructura Empresa →
 * Modelo → Versión que el anexo de un solo año.
 */
mb_internal_encoding('UTF-8');
$lines = explode("\n", file_get_contents(__DIR__.'/comp.txt'));
$norm = fn(string $s) => trim(preg_replace('/\s+/u', ' ', $s));

// Límites: desde "1. Registradas." (tras "C. Código de claves vehiculares.")
// hasta "a) Código de claves vehiculares duplicadas".
$start = $end = null; $inC = false;
foreach ($lines as $i => $l) {
    if (preg_match('/^\s*C\.\s+C[oó]digo de claves vehiculares\.?\s*$/iu', $l)) $inC = true;
    if ($inC && $start === null && preg_match('/^\s*1\.\s+Registradas\.?\s*$/u', $l)) $start = $i;
    if ($start !== null && preg_match('/^\s*a\)\s+C[oó]digo de claves vehiculares duplicadas/iu', $l)) { $end = $i; break; }
}
if ($start === null) { fwrite(STDERR, "No se ubicó '1. Registradas'\n"); exit(1); }
$end ??= count($lines);

$records = [];
$empCode=''; $empName=''; $modName='';
$pending = null; $skipNota = false;

for ($i = $start + 1; $i < $end; $i++) {
    $raw = rtrim($lines[$i]);
    // Footer "NOTA:" (4 líneas) → saltar hasta la línea "Página X de Y" inclusive.
    if ($skipNota) { if (preg_match('/P[aá]gina\s+\d+\s+de\s+\d+/u', $raw)) $skipNota = false; continue; }
    if (preg_match('/^\s*NOTA:/u', $raw)) { $skipNota = true; continue; }
    if (preg_match('/P[aá]gina\s+\d+\s+de\s+\d+/u', $raw)) continue;
    if (trim($raw) === '') continue;
    if (preg_match('/DIARIO OFICIAL/u', $raw)) continue;
    if (preg_match('/^\s*\d{1,3}\s*$/', $raw)) continue;
    if (preg_match('/^\s*1\.\s+Registradas\.?\s*$/u', $raw)) continue;

    if (preg_match('/Empresa\s+([0-9A-Z]{2})\s*:\s*(.*)$/u', $raw, $m)) {
        $empCode=$m[1]; $empName=$norm($m[2]); $modName=''; $pending=['tipo'=>'emp']; continue;
    }
    if (preg_match('/Modelo\s+([0-9A-Z]{2})\s*:\s*(.*)$/u', $raw, $m)) {
        $modName=$norm($m[2]); $pending=['tipo'=>'mod']; continue;
    }
    if (preg_match('/^\s*([0-9][0-9A-Z]{6})\s+(?:Versi[oó]n\s+)?([0-9A-Z]{2})\s*:\s*(.*)$/u', $raw, $m)) {
        $records[] = ['clave'=>$m[1],'empName'=>$empName,'modName'=>$modName,'version'=>$norm($m[3])];
        $pending=['tipo'=>'ver','idx'=>count($records)-1]; continue;
    }
    $cont = $norm($raw);
    if ($cont==='' || $pending===null) continue;
    if ($pending['tipo']==='emp')     $empName=$norm($empName.' '.$cont);
    elseif ($pending['tipo']==='mod') $modName=$norm($modName.' '.$cont);
    elseif ($pending['tipo']==='ver') $records[$pending['idx']]['version']=$norm($records[$pending['idx']]['version'].' '.$cont);
}

// Dedupe por clave (la última publicación prevalece).
$porClave = [];
foreach ($records as $r) $porClave[$r['clave']] = $r;

// Quita frases de ACCESORIOS eléctricos (equipo/espejos/vidrios/dirección…
// eléctricos) para no confundirlas con propulsión eléctrica.
function sinAccesoriosElectricos(string $u): string {
    return preg_replace(
        '/\b(EQUIPO|ESPEJOS?|DIRECCI[OÓ]N|SERVODIRECCI[OÓ]N|ASIENTOS?|VENTANAS?|VIDRIOS?|CRISTALES?|CERRADURAS?|QUEMACOCOS|CAJUELA|PORT[OÓ]N|BOMBA|VENTILADOR|FRENOS?|PARKING|DESEMPA\w*|ELEVAVIDRIOS?|LIMPIA\w*)\s+EL[EÉ]CTRIC[OA]S?\b/u',
        ' ', $u);
}

function clasifica(string $modelo, string $desc, string $clave): array {
    $u  = mb_strtoupper($desc,'UTF-8');
    $um = mb_strtoupper($modelo,'UTF-8');
    $has = fn(string $t, array $ks)=>(bool)array_filter($ks, fn($k)=>mb_strpos($t,$k)!==false);
    if ($has($u,['FUEL CELL','HYDROGEN','HIDROGENO','HIDRÓGENO']) || preg_match('/HIDR[OÓ]GEN/u',$um))
        return ['FCEV',['EsHidrogeno'=>1]];
    if ($has($u,['PHEV','PLUG-IN','PLUGIN','PLUG IN','ENCHUFABLE']))
        return ['PHEV',['EsHibrido'=>1,'EsHibridoConectable'=>1]];
    if ($has($u,['HEV','HYBRID','HYBRIDO','HIBRIDO','HÍBRIDO','MILD HYBRID','MILD-HYBRID','MICRO HYBRID','MHEV'])
        || preg_match('/\bMH\b/u',$u) || preg_match('/H[IÍ]BRID/u',$um))
        return ['HEV',['EsHibrido'=>1]];
    // EV: el modelo del SAT rotula los eléctricos ("… Eléctrico/a"), o señales
    // fuertes en la versión (sin accesorios): motor/tracción eléctrica, BEV,
    // \bEV\b, kWh, e-Power/e-Tron/e-Rev, 100% eléctrico.
    if (preg_match('/EL[EÉ]CTRIC[OA]/u',$um)
        || preg_match('/MOTOR\s+EL[EÉ]CTRIC|TRACCI[OÓ]N\s+EL[EÉ]CTRIC|PROPULSI[OÓ]N\s+EL[EÉ]CTRIC|100%\s*EL[EÉ]CTRIC|TOTALMENTE\s+EL[EÉ]CTRIC|\bBEV\b|\bEV\b|\bKWH\b|E-POWER|E-TRON|E-REV/u',$u))
        return ['EV',['EsElectrico'=>1]];
    if ($has($u,['DIESEL','DIÉSEL'])) return ['DIESEL',['EsDiesel'=>1]];
    if (trim($desc)==='') return ['DESCONOCIDO',[]];
    $d1 = $clave[0] ?? '';
    if ($d1==='6' || $d1==='9') return ['DESCONOCIDO',[]];
    return ['GASOLINA',['EsGasolina'=>1]];
}

// Quita anotaciones de trámite que el compilado intercala en el texto
// (p.ej. "Clave 9760101. - Adicionada en la Décima Modificación al Anexo 15...").
$limpia = function (string $s): string {
    $s = preg_replace('/\s*Clave\s+\d{6,7}\b.*$/iu', '', $s);
    $s = preg_replace('/\s*[-–]?\s*(Adicionad[ao]|Modificad[ao]|Publicad[ao]|Eliminad[ao])\s+en\b.*$/iu', '', $s);
    $s = preg_replace('/\s*(Modificaci[oó]n|Resoluci[oó]n)\s+.*Anexo\s+15.*$/iu', '', $s);
    return trim(preg_replace('/\s+/u', ' ', $s));
};

$out = [];
foreach ($porClave as $r) {
    $r['modName'] = $limpia($r['modName']);
    $r['version'] = $limpia($r['version']);
    $desc = $r['version'];
    [$tipo,$flags] = clasifica($r['modName'], $desc, $r['clave']);
    $requiere = in_array($tipo,['HEV','PHEV','EV','FCEV','DESCONOCIDO'],true)?1:0;
    $marca = null;
    if (preg_match('/Marca\s+([A-Za-zÁÉÍÓÚÑ][\w\-]*)/u',$r['modName'],$mm)) $marca=$mm[1];
    elseif ($r['modName']!=='') $marca=preg_split('/\s+/u',$r['modName'])[0];
    $cil=null; if (preg_match('/(\d+\.\d+)\s*lts?\.?/u',$desc,$mc)) $cil=(float)$mc[1];
    $cils=null; if (preg_match('/(\d+)\s*cil\.?/u',$desc,$mc)) $cils=(int)$mc[1]; elseif (preg_match('/\b([VILD])(\d)\b/u',$desc,$mc)) $cils=(int)$mc[2];
    $trans=null;
    if (preg_match('/\bCVT\b/u',$desc)) $trans='CVT';
    elseif (preg_match('/\bT\/M\b|\bmanual\b/iu',$desc)) $trans='Manual';
    elseif (preg_match('/\bT\/A\b|\baut\b|autom[aá]tic|\b(DSG|PDK|DCT)\b/iu',$desc)) $trans='Automática';
    $pts=null; if (preg_match('/(\d)\s*(?:puertas?|ptas?\.?)/u',$r['modName'].' '.$desc,$mp)) $pts=(int)$mp[1];
    $motor=null; if (preg_match('/motor\s+([^,]+)/iu',$desc,$mo)) $motor=trim($mo[1]); elseif ($cil!==null) $motor=$cil.' lts.'; elseif ($tipo==='EV') $motor='Eléctrico';
    $obs=null; $d1=$r['clave'][0]??'';
    if ($tipo==='DESCONOCIDO') $obs=($desc==='')?'Sin descripción en el SAT.':'Sin palabra clave de propulsión; la clave (dígito '.$d1.') sugiere híbrido/eléctrico — revisar.';
    elseif ($tipo==='GASOLINA' && preg_match('/\bPBV\b|Kg\.|Tractocam|Cami[oó]n|Chas[ií]s/u',$desc)) $obs='Vehículo pesado sin combustible declarado; clasificado GASOLINA por defecto — verificar (posible diésel).';

    $out[] = [
        'ClaveVehicular'=>$r['clave'],'Empresa'=>$r['empName'],'Marca'=>$marca,'SubMarca'=>null,
        'Modelo'=>$r['modName'],'Version'=>$desc,'DescripcionCompleta'=>$norm($r['empName'].' | '.$r['modName'].' | '.$desc),
        'Motor'=>$motor,'Cilindrada'=>$cil,'Cilindros'=>$cils,'Transmision'=>$trans,'Puertas'=>$pts,
        'TipoPropulsion'=>$tipo,'EsGasolina'=>$flags['EsGasolina']??0,'EsDiesel'=>$flags['EsDiesel']??0,
        'EsHibrido'=>$flags['EsHibrido']??0,'EsHibridoConectable'=>$flags['EsHibridoConectable']??0,
        'EsElectrico'=>$flags['EsElectrico']??0,'EsHidrogeno'=>$flags['EsHidrogeno']??0,
        'RequiereRevisionISAN'=>$requiere,'Observaciones'=>$obs,
    ];
}

file_put_contents(__DIR__.'/records_full.json', json_encode($out, JSON_UNESCAPED_UNICODE));
$claves=array_column($out,'ClaveVehicular');
$byTipo=array_count_values(array_column($out,'TipoPropulsion'));
echo "Filas parseadas: ".count($records)." | claves únicas: ".count($out)."\n";
echo "Duplicadas colapsadas: ".(count($records)-count($out))."\n";
echo "Empresas: ".count(array_unique(array_column($out,'Empresa')))." | Marcas: ".count(array_unique(array_filter(array_column($out,'Marca'))))." | Modelos: ".count(array_unique(array_column($out,'Modelo')))."\n";
echo "Sin descripción: ".count(array_filter($out,fn($r)=>trim($r['Version'])===''))."\n";
foreach (['GASOLINA','DIESEL','HEV','PHEV','EV','FCEV','DESCONOCIDO'] as $t) echo "  $t: ".($byTipo[$t]??0)."\n";
echo "Requieren revisión ISAN: ".count(array_filter($out,fn($r)=>$r['RequiereRevisionISAN']===1))."\n";
