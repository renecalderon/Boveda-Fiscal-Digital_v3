<?php
/**
 * Script para diagnosticar directamente el método getDocumentosPorCategoria
 * Ejecutar desde línea de comandos:
 * php public/diagnostico-directo.php
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\ProveedorController;
use Illuminate\Http\Request;
use App\Models\CategoriaProveedor;
use App\Models\CategoriaDocumentoRequisito;
use App\Models\TipoDocumento;
use App\Models\Proveedor;

// Función para mostrar información formateada
function mostrarInfo($titulo, $info) {
    echo "\n" . str_repeat('=', 80) . "\n";
    echo "$titulo\n";
    echo str_repeat('-', strlen($titulo)) . "\n";
    
    if (is_array($info) || is_object($info)) {
        print_r($info);
    } else {
        echo $info . "\n";
    }
}

echo "\n===== DIAGNÓSTICO DIRECTO DE getDocumentosPorCategoria =====\n";

// Parámetros (modifica estos valores según necesites probar)
$categoriaId = 1; // Categoría con ID 1
$proveedorId = 1; // Proveedor con ID 1
$tipoPersona = 'ambos';
$debug = true;

// Mostrar información de los parámetros
mostrarInfo("PARÁMETROS DE DIAGNÓSTICO", [
    'categoriaId' => $categoriaId,
    'proveedorId' => $proveedorId,
    'tipoPersona' => $tipoPersona,
    'debug' => $debug ? 'true' : 'false',
]);

// Verificar categoría
$categoria = CategoriaProveedor::find($categoriaId);
if ($categoria) {
    mostrarInfo("CATEGORÍA ENCONTRADA", $categoria->toArray());
} else {
    mostrarInfo("ERROR", "No se encontró la categoría con ID: $categoriaId");
    exit(1);
}

// Verificar proveedor
if ($proveedorId) {
    $proveedor = Proveedor::find($proveedorId);
    if ($proveedor) {
        mostrarInfo("PROVEEDOR ENCONTRADO", [
            'id' => $proveedor->id,
            'nombre' => $proveedor->nombre,
            'tipo_persona' => $proveedor->tipo_persona,
        ]);
        
        // Actualizar tipo de persona desde el proveedor si no se especificó
        if (!$tipoPersona || $tipoPersona == 'ambos') {
            $tipoPersona = $proveedor->tipo_persona ?: 'ambos';
            echo "\nUsando tipo de persona del proveedor: $tipoPersona\n";
        }
    } else {
        mostrarInfo("ADVERTENCIA", "No se encontró el proveedor con ID: $proveedorId");
    }
}

// Verificar documentos requisitos sin filtros
$requisitos = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId)->get();
if ($requisitos->isEmpty()) {
    mostrarInfo("ERROR", "No hay requisitos configurados para la categoría con ID: $categoriaId");
    
    // Mostrar total de requisitos en la base de datos
    $totalRequisitos = CategoriaDocumentoRequisito::count();
    echo "\nTotal de requisitos en la base de datos: $totalRequisitos\n";
    
    if ($totalRequisitos > 0) {
        // Mostrar ejemplos de algunas categorías que sí tienen requisitos
        $categoriaConRequisitos = CategoriaDocumentoRequisito::select('categoria_id')
            ->distinct()
            ->limit(5)
            ->get()
            ->pluck('categoria_id');
        
        echo "\nCategorías que sí tienen requisitos: " . $categoriaConRequisitos->implode(', ') . "\n";
    } else {
        echo "\nLa tabla categoria_documento_requisitos está vacía.\n";
    }
    
    // Verificar si hay documentos en la tabla tipo_documentos
    $totalDocumentos = TipoDocumento::count();
    echo "\nTotal de documentos en la tabla tipo_documentos: $totalDocumentos\n";
    
    // Proponer solución
    echo "\nSOLUCIÓN RECOMENDADA: Necesitas configurar requisitos de documentos para la categoría ID: $categoriaId\n";
    exit(1);
} else {
    mostrarInfo("REQUISITOS ENCONTRADOS SIN FILTRO", [
        'total' => $requisitos->count(),
        'primeros 3' => $requisitos->take(3)->map(function($req) {
            return [
                'id' => $req->id,
                'categoria_id' => $req->categoria_id,
                'documento_id' => $req->documento_id,
                'aplica_a' => $req->aplica_a,
                'es_obligatorio' => $req->es_obligatorio ? 'Sí' : 'No',
            ];
        })->toArray()
    ]);
}

// Crear consulta de requisitos con filtro de tipo de persona
$query = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId);

if ($tipoPersona != 'ambos') {
    echo "\nAplicando filtro para tipo de persona: $tipoPersona\n";
    
    $query->where(function($q) use ($tipoPersona) {
        $q->where('aplica_a', $tipoPersona)
          ->orWhere('aplica_a', 'ambos')
          ->orWhereNull('aplica_a');
    });
}

// Agregar relación con documento
$query->with('documento');

// Mostrar SQL que se ejecutará
$sql = $query->toSql();
$bindings = $query->getBindings();

mostrarInfo("SQL A EJECUTAR", $sql);
mostrarInfo("BINDINGS", $bindings);

// Ejecutar consulta
$documentosRequisitos = $query->get();

mostrarInfo("RESULTADO DE CONSULTA CON FILTRO", [
    'total' => $documentosRequisitos->count(),
]);

// Verificar que los documentos tengan relación cargada
$conRelacion = 0;
$sinRelacion = 0;

foreach ($documentosRequisitos as $req) {
    if (isset($req->documento)) {
        $conRelacion++;
    } else {
        $sinRelacion++;
    }
}

mostrarInfo("ESTADO DE RELACIONES", [
    'Con relación documento' => $conRelacion,
    'Sin relación documento' => $sinRelacion,
]);

// Si hay documentos sin relación, verificar los documentos directamente
if ($sinRelacion > 0) {
    echo "\nVerificando documentos faltantes directamente...\n";
    
    $problemasDetectados = [];
    
    foreach ($documentosRequisitos as $req) {
        if (!isset($req->documento)) {
            $doc = TipoDocumento::find($req->documento_id);
            if ($doc) {
                echo "- Documento encontrado manualmente: ID {$req->documento_id}, Nombre: {$doc->nombre}\n";
            } else {
                echo "- PROBLEMA: Documento con ID {$req->documento_id} no existe en la tabla tipo_documentos\n";
                $problemasDetectados[] = "El documento referenciado con ID {$req->documento_id} no existe";
            }
        }
    }
    
    if (!empty($problemasDetectados)) {
        mostrarInfo("PROBLEMAS DETECTADOS", $problemasDetectados);
        
        echo "\nSOLUCIÓN RECOMENDADA: Corrige los documentos faltantes o elimina las referencias incorrectas.\n";
    }
}

// Verificar documentos existentes para este proveedor
if ($proveedorId) {
    $documentosExistentes = \App\Models\DocumentoProveedor::where('proveedor_id', $proveedorId)->get();
    
    mostrarInfo("DOCUMENTOS YA CARGADOS PARA ESTE PROVEEDOR", [
        'total' => $documentosExistentes->count(),
        'documentos' => $documentosExistentes->take(3)->map(function($doc) {
            return [
                'id' => $doc->id,
                'proveedor_id' => $doc->proveedor_id,
                'tipo_documento_id' => $doc->tipo_documento_id,
                'archivo' => $doc->archivo,
                'fecha' => $doc->created_at ? $doc->created_at->format('Y-m-d') : 'N/A',
            ];
        })->toArray()
    ]);
}

// Simular la renderización de la vista
echo "\nSimulando renderización de la vista...\n";

try {
    $view = view('proveedores.partials.documentos', [
        'categoria' => $categoria,
        'documentosRequisitos' => $documentosRequisitos,
        'documentosExistentes' => $documentosExistentes ?? collect(),
        'proveedorId' => $proveedorId,
        'tipoPersona' => $tipoPersona,
        'debug' => ['Diagnóstico directo activado']
    ]);
    
    $html = $view->render();
    $longitud = strlen($html);
    
    mostrarInfo("VISTA RENDERIZADA CORRECTAMENTE", "Longitud: $longitud caracteres");
    
    // Guardar el HTML para análisis
    $archivo = __DIR__ . '/vista-output.html';
    file_put_contents($archivo, $html);
    echo "\nHTML guardado en: $archivo\n";
    
    // Mostrar los primeros 500 caracteres
    echo "\nPrimeros 500 caracteres del HTML:\n";
    echo substr($html, 0, 500) . "...\n";
} catch (\Exception $e) {
    mostrarInfo("ERROR AL RENDERIZAR VISTA", [
        'mensaje' => $e->getMessage(),
        'archivo' => $e->getFile(),
        'línea' => $e->getLine(),
    ]);
    echo "\n" . $e->getTraceAsString() . "\n";
}

echo "\n" . str_repeat('=', 80) . "\n";
echo "FIN DEL DIAGNÓSTICO\n";
echo str_repeat('=', 80) . "\n";
