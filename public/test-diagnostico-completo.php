<?php
/**
 * Script de diagnóstico completo para el problema de carga de documentos por categoría
 * 
 * Este script intenta identificar el problema con la carga de documentos por categoría
 * probando directamente las consultas y el proceso de renderizado
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\CategoriaProveedor;
use App\Models\TipoDocumento;
use App\Models\CategoriaDocumentoRequisito;

// Crear archivos de log para pruebas
$logFile = storage_path('logs/diagnostico-completo-' . date('Y-m-d-His') . '.log');

// Función de log
function writeLog($message, $data = null) {
    global $logFile;
    $entry = date('Y-m-d H:i:s') . ' - ' . $message;
    if ($data !== null) {
        $entry .= ': ' . (is_string($data) ? $data : json_encode($data, JSON_PRETTY_PRINT));
    }
    $entry .= PHP_EOL;
    file_put_contents($logFile, $entry, FILE_APPEND);
    echo $entry;
}

// Capturar errores
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    writeLog("ERROR PHP ({$errno}): {$errstr} en {$errfile} línea {$errline}");
    return true;
});

writeLog("Iniciando diagnóstico completo de carga de documentos por categoría");
writeLog("Archivo de log:", $logFile);

// 1. Verificar categorías existentes
try {
    writeLog("PASO 1: Verificando categorías de proveedor existentes");
    $categorias = CategoriaProveedor::all();
    writeLog("Total de categorías:", $categorias->count());
    
    if ($categorias->isEmpty()) {
        writeLog("ERROR: No hay categorías definidas en la base de datos");
    } else {
        foreach ($categorias as $categoria) {
            writeLog("Categoría encontrada: {$categoria->id} - {$categoria->nombre}");
        }
    }
} catch (\Exception $e) {
    writeLog("ERROR al verificar categorías: " . $e->getMessage());
}

// 2. Verificar documentos existentes
try {
    writeLog("\nPASO 2: Verificando tipos de documento existentes");
    $documentos = TipoDocumento::all();
    writeLog("Total de tipos de documento:", $documentos->count());
    
    if ($documentos->isEmpty()) {
        writeLog("ERROR: No hay tipos de documento definidos en la base de datos");
    } else {
        foreach ($documentos->take(5) as $documento) {
            writeLog("Documento encontrado: {$documento->id} - {$documento->nombre}");
        }
        if ($documentos->count() > 5) {
            writeLog("... y " . ($documentos->count() - 5) . " más");
        }
    }
} catch (\Exception $e) {
    writeLog("ERROR al verificar documentos: " . $e->getMessage());
}

// 3. Verificar requisitos por categoría
try {
    writeLog("\nPASO 3: Verificando requisitos por categoría");
    $requisitos = CategoriaDocumentoRequisito::with('documento')->get();
    writeLog("Total de requisitos:", $requisitos->count());
    
    if ($requisitos->isEmpty()) {
        writeLog("ERROR: No hay requisitos definidos en la base de datos");
    } else {
        // Agrupar por categoría
        $porCategoria = $requisitos->groupBy('categoria_id');
        writeLog("Categorías con requisitos:", $porCategoria->count());
        
        foreach ($porCategoria as $categoriaId => $reqs) {
            $categoria = CategoriaProveedor::find($categoriaId);
            $nombreCategoria = $categoria ? $categoria->nombre : 'Desconocida';
            writeLog("Categoría {$categoriaId} ({$nombreCategoria}) tiene {$reqs->count()} requisitos");
            
            // Mostrar algunos requisitos
            foreach ($reqs->take(3) as $req) {
                $nombreDocumento = isset($req->documento) ? $req->documento->nombre : 'Documento no encontrado';
                writeLog(" - Requisito {$req->id}: Documento {$req->documento_id} ({$nombreDocumento})");
                writeLog("   Aplica a: {$req->aplica_a}, Obligatorio: " . ($req->es_obligatorio ? 'Sí' : 'No'));
            }
            
            if ($reqs->count() > 3) {
                writeLog("   ... y " . ($reqs->count() - 3) . " más");
            }
        }
    }
} catch (\Exception $e) {
    writeLog("ERROR al verificar requisitos: " . $e->getMessage());
}

// 4. Probar consulta específica para cada categoría
if ($categorias && $categorias->isNotEmpty()) {
    writeLog("\nPASO 4: Probando consultas específicas para cada categoría");
    
    foreach ($categorias as $categoria) {
        writeLog("\nProbando categoría: {$categoria->id} - {$categoria->nombre}");
        
        try {
            // Consulta sin filtros
            $query = CategoriaDocumentoRequisito::where('categoria_id', $categoria->id);
            $sql = $query->toSql();
            $count = $query->count();
            writeLog("SQL sin filtros: {$sql}");
            writeLog("Resultados sin filtros: {$count}");
            
            // Consulta con filtro de persona física
            $queryFisica = CategoriaDocumentoRequisito::where('categoria_id', $categoria->id)
                ->where(function($q) {
                    $q->where('aplica_a', 'fisica')
                      ->orWhere('aplica_a', 'ambos')
                      ->orWhereNull('aplica_a');
                });
            $sqlFisica = $queryFisica->toSql();
            $countFisica = $queryFisica->count();
            writeLog("SQL para física: {$sqlFisica}");
            writeLog("Resultados para física: {$countFisica}");
            
            // Consulta con filtro de persona moral
            $queryMoral = CategoriaDocumentoRequisito::where('categoria_id', $categoria->id)
                ->where(function($q) {
                    $q->where('aplica_a', 'moral')
                      ->orWhere('aplica_a', 'ambos')
                      ->orWhereNull('aplica_a');
                });
            $sqlMoral = $queryMoral->toSql();
            $countMoral = $queryMoral->count();
            writeLog("SQL para moral: {$sqlMoral}");
            writeLog("Resultados para moral: {$countMoral}");
            
            // Verificar relaciones
            if ($count > 0) {
                $requisitos = $query->with('documento')->get();
                $relacionesOk = 0;
                $relacionesFail = 0;
                
                foreach ($requisitos as $req) {
                    if (isset($req->documento)) {
                        $relacionesOk++;
                    } else {
                        $relacionesFail++;
                        writeLog("ALERTA: Requisito {$req->id} no tiene relación de documento");
                    }
                }
                
                writeLog("Relaciones cargadas correctamente: {$relacionesOk}");
                writeLog("Relaciones con fallos: {$relacionesFail}");
            }
        } catch (\Exception $e) {
            writeLog("ERROR al probar consultas para categoría {$categoria->id}: " . $e->getMessage());
        }
    }
}

// 5. Verificar la estructura de la tabla
try {
    writeLog("\nPASO 5: Verificando estructura de las tablas");
    
    // Estructura de categorias_proveedores
    $estructuraCategorias = DB::select('DESCRIBE categorias_proveedores');
    writeLog("Estructura de tabla categorias_proveedores:");
    foreach ($estructuraCategorias as $columna) {
        writeLog(" - {$columna->Field}: {$columna->Type}, {$columna->Null}, {$columna->Key}, {$columna->Default}");
    }
    
    // Estructura de tipo_documentos
    $estructuraDocumentos = DB::select('DESCRIBE tipo_documentos');
    writeLog("Estructura de tabla tipo_documentos:");
    foreach ($estructuraDocumentos as $columna) {
        writeLog(" - {$columna->Field}: {$columna->Type}, {$columna->Null}, {$columna->Key}, {$columna->Default}");
    }
    
    // Estructura de categoria_documento_requisitos
    $estructuraRequisitos = DB::select('DESCRIBE categoria_documento_requisitos');
    writeLog("Estructura de tabla categoria_documento_requisitos:");
    foreach ($estructuraRequisitos as $columna) {
        writeLog(" - {$columna->Field}: {$columna->Type}, {$columna->Null}, {$columna->Key}, {$columna->Default}");
    }
} catch (\Exception $e) {
    writeLog("ERROR al verificar estructura de tablas: " . $e->getMessage());
}

writeLog("\nDiagnóstico completo finalizado. Revise el archivo de log para más detalles: {$logFile}");

// Crear una versión HTML con los resultados para mejor visualización
$htmlOutput = '<!DOCTYPE html>
<html>
<head>
    <title>Diagnóstico de Documentos por Categoría</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <style>
        body { padding: 20px; }
        pre { background-color: #f8f9fa; padding: 15px; border-radius: 5px; }
        .success { color: green; }
        .warning { color: orange; }
        .error { color: red; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Diagnóstico de Documentos por Categoría</h1>
        <p class="lead">Resultados generados el: ' . date('Y-m-d H:i:s') . '</p>
        
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                Resultado del diagnóstico
            </div>
            <div class="card-body">
                <pre>' . htmlspecialchars(file_get_contents($logFile)) . '</pre>
            </div>
        </div>
        
        <p>Para realizar pruebas adicionales, puede usar los siguientes enlaces:</p>
        <ul>
            <li><a href="test-categorias.php" target="_blank">Probar listado de categorías</a></li>
            <li><a href="test-docs.php" target="_blank">Probar listado de documentos</a></li>
        </ul>
    </div>
</body>
</html>';

file_put_contents(__DIR__ . '/test-diagnostico-completo.html', $htmlOutput);
echo "Se ha generado un reporte HTML en: /public/test-diagnostico-completo.html";
