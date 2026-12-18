<?php
// Script para verificar si las categorías y documentos están presentes en la base de datos

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../bootstrap/app.php';

use App\Models\CategoriaProveedor;
use App\Models\CategoriaDocumentoRequisito;
use App\Models\TipoDocumento;
use Illuminate\Support\Facades\Log;

// Iniciar la aplicación para poder usar los modelos
$app = app();
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Función para mostrar resultados formateados en HTML
function showResults($title, $data) {
    echo "<h2>" . htmlspecialchars($title) . "</h2>";
    echo "<pre>";
    print_r($data);
    echo "</pre>";
    echo "<hr>";
}

// Encabezado HTML
echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Verificación de Categorías y Documentos</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; line-height: 1.6; }
        h1, h2 { color: #2c3e50; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 5px; overflow: auto; }
        .success { color: green; }
        .error { color: red; }
        hr { margin: 20px 0; border: 0; border-top: 1px solid #eee; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
    </style>
</head>
<body>
    <h1>Verificación de Categorías y Documentos</h1>";

try {
    // 1. Verificar todas las categorías disponibles
    $categorias = CategoriaProveedor::all();
    showResults("Categorías disponibles (" . count($categorias) . ")", $categorias->toArray());

    // 2. Verificar todos los tipos de documentos
    $documentos = TipoDocumento::all();
    showResults("Tipos de documentos disponibles (" . count($documentos) . ")", $documentos->toArray());

    // 3. Verificar documentos requeridos por categoría
    echo "<h2>Documentos requeridos por categoría</h2>";
    echo "<table border='1'>";
    echo "<tr><th>Categoría ID</th><th>Categoría</th><th>Documentos Requeridos</th></tr>";
    
    foreach ($categorias as $categoria) {
        $requisitos = CategoriaDocumentoRequisito::where('categoria_id', $categoria->id)
            ->with('documento')
            ->get();
            
        echo "<tr>";
        echo "<td>" . htmlspecialchars($categoria->id) . "</td>";
        echo "<td>" . htmlspecialchars($categoria->nombre) . "</td>";
        echo "<td>";
        
        if ($requisitos->count() > 0) {
            echo "<ul>";
            foreach ($requisitos as $req) {
                $nombreDocumento = isset($req->documento) ? $req->documento->nombre : "Documento no encontrado (ID: {$req->documento_id})";
                $obligatorio = $req->es_obligatorio ? "Obligatorio" : "Opcional";
                $aplica = isset($req->aplica_a) ? ucfirst($req->aplica_a) : "Ambos";
                
                echo "<li>" . htmlspecialchars($nombreDocumento) . " - $obligatorio - Aplica a: $aplica</li>";
            }
            echo "</ul>";
        } else {
            echo "<span class='error'>No hay documentos requeridos para esta categoría</span>";
        }
        
        echo "</td></tr>";
    }
    
    echo "</table>";
    
    // 4. Verificar estructura de la relación
    echo "<h2>Estructura de la relación documento</h2>";
    
    $primerRequisito = CategoriaDocumentoRequisito::with('documento')->first();
    
    if ($primerRequisito) {
        echo "<p>ID del primer requisito: " . $primerRequisito->id . "</p>";
        echo "<p>Documento_id: " . $primerRequisito->documento_id . "</p>";
        
        if (isset($primerRequisito->documento)) {
            echo "<p class='success'>La relación documento está presente</p>";
            echo "<pre>";
            print_r($primerRequisito->documento->toArray());
            echo "</pre>";
        } else {
            echo "<p class='error'>La relación documento NO está presente</p>";
            
            // Intentar cargar el documento directamente
            $documentoDirecto = TipoDocumento::find($primerRequisito->documento_id);
            if ($documentoDirecto) {
                echo "<p>El documento existe cuando se busca directamente:</p>";
                echo "<pre>";
                print_r($documentoDirecto->toArray());
                echo "</pre>";
            } else {
                echo "<p class='error'>El documento no existe ni siquiera buscando directamente por ID</p>";
            }
        }
    } else {
        echo "<p class='error'>No hay requisitos de documentos en la base de datos</p>";
    }
    
} catch (Exception $e) {
    echo "<div class='error'>";
    echo "<h2>Error</h2>";
    echo "<p>Message: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>File: " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p>Line: " . $e->getLine() . "</p>";
    echo "<h3>Stack trace:</h3>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    echo "</div>";
}

echo "</body></html>";
