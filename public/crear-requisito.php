<?php
/**
 * Script para crear un requisito de documento para una categoría
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CategoriaDocumentoRequisito;

// Verificar si es una solicitud POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Acceso denegado";
    exit;
}

// Obtener los datos del formulario
$categoriaId = $_POST['categoria_id'] ?? null;
$documentoId = $_POST['documento_id'] ?? null;
$esObligatorio = isset($_POST['es_obligatorio']) ? (bool)$_POST['es_obligatorio'] : false;
$aplicaA = $_POST['aplica_a'] ?? 'ambos';

// Validar los datos
if (!$categoriaId || !$documentoId) {
    echo "Faltan datos requeridos";
    exit;
}

try {
    // Crear el nuevo requisito
    $requisito = new CategoriaDocumentoRequisito();
    $requisito->categoria_id = $categoriaId;
    $requisito->documento_id = $documentoId;
    $requisito->es_obligatorio = $esObligatorio;
    $requisito->aplica_a = $aplicaA;
    $requisito->save();
    
    // Redireccionar de vuelta a la página de verificación
    header("Location: verificar-documentos.php?categoria={$categoriaId}&success=1");
} catch (\Exception $e) {
    echo "Error al crear el requisito: " . $e->getMessage();
}
