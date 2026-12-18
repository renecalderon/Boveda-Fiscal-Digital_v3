<?php
// Script para probar directamente el método getDocumentosPorCategoria

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../bootstrap/app.php';

use App\Http\Controllers\ProveedorController;
use Illuminate\Http\Request;

// Iniciar la aplicación para poder usar los controladores
$app = app();
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Encabezado HTML
echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Test de Documentos por Categoría</title>
    <link rel='stylesheet' href='https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css'>
    <style>
        body { padding: 20px; }
        .result-container { margin-top: 20px; border: 1px solid #ddd; border-radius: 5px; padding: 15px; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>Test de Documentos por Categoría</h1>";

// Crear formulario para probar
echo "<div class='card'>
    <div class='card-header'>Seleccionar parámetros para probar</div>
    <div class='card-body'>
        <form method='GET' action='" . $_SERVER['PHP_SELF'] . "'>
            <div class='form-group'>
                <label for='categoria_id'>Categoría ID:</label>
                <select name='categoria_id' id='categoria_id' class='form-control'>";

// Obtener categorías para mostrar en el select
$categorias = \App\Models\CategoriaProveedor::all();
foreach ($categorias as $categoria) {
    $selected = (isset($_GET['categoria_id']) && $_GET['categoria_id'] == $categoria->id) ? 'selected' : '';
    echo "<option value='{$categoria->id}' {$selected}>{$categoria->nombre} (ID: {$categoria->id})</option>";
}

echo "</select>
            </div>
            <div class='form-group'>
                <label for='proveedor_id'>Proveedor ID (opcional):</label>
                <input type='text' name='proveedor_id' id='proveedor_id' class='form-control' value='" . (isset($_GET['proveedor_id']) ? htmlspecialchars($_GET['proveedor_id']) : '') . "'>
            </div>
            <button type='submit' class='btn btn-primary'>Probar</button>
        </form>
    </div>
</div>";

// Si se enviaron parámetros, ejecutar el método del controlador
if (isset($_GET['categoria_id'])) {
    echo "<h2 class='mt-4'>Resultados:</h2>";
    echo "<div class='alert alert-info'>
        Ejecutando prueba con Categoría ID: " . htmlspecialchars($_GET['categoria_id']) . 
        (isset($_GET['proveedor_id']) && $_GET['proveedor_id'] ? ", Proveedor ID: " . htmlspecialchars($_GET['proveedor_id']) : '') . "
    </div>";
    
    try {
        // Crear una instancia del controlador
        $controller = app(ProveedorController::class);
        
        // Crear un objeto Request con los parámetros
        $request = new Request($_GET);
        
        // Ejecutar el método
        $result = $controller->getDocumentosPorCategoria($request);
        
        echo "<div class='result-container'>";
        echo "<h3>Respuesta del controlador:</h3>";
        echo "<div class='response-content'>";
        echo $result; // Mostrar la respuesta HTML directamente
        echo "</div>";
        echo "</div>";
        
        // Mostrar información de depuración adicional
        $categoria = \App\Models\CategoriaProveedor::find($_GET['categoria_id']);
        $requisitos = \App\Models\CategoriaDocumentoRequisito::where('categoria_id', $_GET['categoria_id'])->with('documento')->get();
        
        echo "<div class='card mt-4'>
            <div class='card-header'>Información de depuración</div>
            <div class='card-body'>
                <h5>Categoría:</h5>
                <pre>" . print_r($categoria ? $categoria->toArray() : 'No encontrada', true) . "</pre>
                
                <h5>Requisitos encontrados (" . count($requisitos) . "):</h5>
                <pre>" . print_r($requisitos->toArray(), true) . "</pre>
            </div>
        </div>";
        
    } catch (Exception $e) {
        echo "<div class='alert alert-danger'>
            <h3>Error</h3>
            <p><strong>Mensaje:</strong> " . htmlspecialchars($e->getMessage()) . "</p>
            <p><strong>Archivo:</strong> " . htmlspecialchars($e->getFile()) . "</p>
            <p><strong>Línea:</strong> " . $e->getLine() . "</p>
            <h5>Stack trace:</h5>
            <pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>
        </div>";
    }
}

// Mostrar los últimos logs
echo "<div class='card mt-4'>
    <div class='card-header'>Últimas entradas de log</div>
    <div class='card-body'>
        <pre>";
$logFile = storage_path('logs/laravel.log');
if (file_exists($logFile)) {
    $logs = file_get_contents($logFile);
    // Mostrar solo las últimas 50 líneas del log
    $lines = explode("\n", $logs);
    $last50Lines = array_slice($lines, -50);
    echo htmlspecialchars(implode("\n", $last50Lines));
} else {
    echo "No se encontró el archivo de log.";
}
echo "</pre>
    </div>
</div>";

echo "</div>
    <script src='https://code.jquery.com/jquery-3.5.1.slim.min.js'></script>
    <script src='https://cdn.jsdelivr.net/npm/@popperjs/core@2.5.4/dist/umd/popper.min.js'></script>
    <script src='https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js'></script>
</body>
</html>";
