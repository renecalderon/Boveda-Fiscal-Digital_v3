<?php
/**
 * Script para probar la funcionalidad de API de documentos por categoría
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CategoriaProveedor;
use Illuminate\Http\Request;

// Crear una instancia de Request simulada
$request = new Request();

// Obtener los parámetros de la URL
$categoriaId = $_GET['categoria_id'] ?? null;
$tipoPersona = $_GET['tipo_persona'] ?? 'ambos';

// Establecer los parámetros en el objeto Request
$request->merge([
    'categoria_id' => $categoriaId,
    'tipo_persona' => $tipoPersona
]);

// Cabecera para JSON
header('Content-Type: application/json');

// Verificar si se proporcionó una categoría
if (!$categoriaId) {
    echo json_encode(['error' => 'Categoría no especificada']);
    exit;
}

try {
    // Encontrar la categoría
    $categoria = CategoriaProveedor::find($categoriaId);
    
    if (!$categoria) {
        echo json_encode(['error' => 'Categoría no encontrada']);
        exit;
    }
    
    // Verificar si existe el método documentosPorTipoPersona
    if (!method_exists($categoria, 'documentosPorTipoPersona')) {
        echo json_encode(['error' => 'El método documentosPorTipoPersona no existe en el modelo CategoriaProveedor']);
        exit;
    }
    
    // Obtener los documentos por tipo de persona
    $documentos = $categoria->documentosPorTipoPersona($tipoPersona);
    
    // Convertir a array para devolver como JSON
    $result = [];
    foreach ($documentos as $doc) {
        $result[] = [
            'id' => $doc->id,
            'nombre' => $doc->nombre,
            'descripcion' => $doc->descripcion,
            'es_obligatorio' => (bool)$doc->pivot->es_obligatorio,
            'aplica_a' => $doc->pivot->aplica_a
        ];
    }
    
    echo json_encode($result);
} catch (\Exception $e) {
    echo json_encode(['error' => 'Error: ' . $e->getMessage()]);
}
