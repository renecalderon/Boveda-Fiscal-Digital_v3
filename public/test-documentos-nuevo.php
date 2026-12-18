<?php
// Cargar el framework
require_once __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Configuración de log
error_log('===== INICIO DE PRUEBA NUEVA =====');

try {
    // Prueba 1: Verificar que las categorías existen
    $categorias = \App\Models\CategoriaProveedor::all();
    error_log("Categorías disponibles: " . $categorias->count());
    
    // Prueba 2: Verificar que los tipos de documentos existen
    $tiposDoc = \App\Models\TipoDocumento::all();
    error_log("Tipos de documentos disponibles: " . $tiposDoc->count());
    
    // Prueba 3: Verificar que los requisitos existen
    $requisitos = \App\Models\CategoriaDocumentoRequisito::all();
    error_log("Requisitos disponibles: " . $requisitos->count());
    
    // Prueba 4: Probar el funcionamiento de getDocumentosPorCategoria para categoría ID 1
    $categoriaId = 1;
    $categoria = \App\Models\CategoriaProveedor::findOrFail($categoriaId);
    error_log("Categoría encontrada: " . $categoria->nombre);
    
    // Obtener documentos para esta categoría
    $query = \App\Models\CategoriaDocumentoRequisito::where('categoria_id', $categoriaId);
    $query->with('documento');
    $documentosRequisitos = $query->get();
    
    error_log("Documentos requisitos para categoría {$categoriaId}: " . $documentosRequisitos->count());
    
    // Verificar que la relación con documento funciona
    foreach ($documentosRequisitos as $index => $requisito) {
        error_log("Requisito {$index} - Documento cargado: " . (isset($requisito->documento) ? 'SI' : 'NO'));
        if (isset($requisito->documento)) {
            error_log("  - Nombre del documento: " . $requisito->documento->nombre);
        }
    }
    
    // Prueba 5: Renderizar la vista para probar que funciona
    $view = view('proveedores.partials.documentos', [
        'categoria' => $categoria,
        'documentosRequisitos' => $documentosRequisitos,
        'documentosExistentes' => [],
        'proveedorId' => null
    ])->render();
    
    error_log("Vista renderizada correctamente, longitud: " . strlen($view));
    
    echo "<h2>Prueba completada correctamente</h2>";
    echo "<p>Se han encontrado {$categorias->count()} categorías.</p>";
    echo "<p>Se han encontrado {$tiposDoc->count()} tipos de documentos.</p>";
    echo "<p>Se han encontrado {$requisitos->count()} requisitos.</p>";
    echo "<p>Para la categoría '{$categoria->nombre}' hay {$documentosRequisitos->count()} documentos requisitos.</p>";
    echo "<p>La vista se ha renderizado correctamente.</p>";
    
} catch (\Exception $e) {
    error_log("ERROR: " . $e->getMessage());
    error_log("File: " . $e->getFile() . " on line " . $e->getLine());
    error_log("Trace: " . $e->getTraceAsString());
    
    echo "<h2>Error en la prueba</h2>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
    echo "<p>Archivo: " . $e->getFile() . " en línea " . $e->getLine() . "</p>";
}

error_log('===== FIN DE PRUEBA NUEVA =====');
