<?php
/**
 * Script para actualizar el modelo CategoriaProveedor
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CategoriaProveedor;
use App\Models\CategoriaDocumentoRequisito;
use App\Models\TipoDocumento;
use Illuminate\Support\Facades\Schema;

echo "<!DOCTYPE html>
<html>
<head>
    <title>Actualización de CategoriaProveedor</title>
    <meta charset=\"utf-8\">
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; line-height: 1.6; }
        h1, h2 { color: #333; }
        pre { background: #f5f5f5; padding: 10px; border: 1px solid #ddd; overflow: auto; }
        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
        .code { font-family: monospace; }
    </style>
</head>
<body>";

echo "<h1>Actualización del Modelo CategoriaProveedor</h1>";

// Verificar la estructura de la tabla relacionada
echo "<h2>Verificación de Tabla categoria_documento_requisitos</h2>";

try {
    $tableName = CategoriaDocumentoRequisito::getTable();
    
    if (Schema::hasTable($tableName)) {
        $columns = Schema::getColumnListing($tableName);
        echo "<p>Columnas encontradas en {$tableName}:</p>";
        echo "<ul>";
        foreach ($columns as $column) {
            echo "<li>{$column}</li>";
        }
        echo "</ul>";
        
        // Verificar si existe la columna aplica_a
        $tieneAplicaA = in_array('aplica_a', $columns);
        
        if ($tieneAplicaA) {
            echo "<p class='success'>La columna 'aplica_a' existe en la tabla.</p>";
        } else {
            echo "<p class='error'>La columna 'aplica_a' no existe en la tabla. Esto puede causar problemas.</p>";
        }
        
        // Verificar si existe la columna tipo_persona (columna antigua)
        $tieneTipoPersona = in_array('tipo_persona', $columns);
        
        if ($tieneTipoPersona) {
            echo "<p class='warning'>La columna 'tipo_persona' existe en la tabla (posiblemente obsoleta).</p>";
        } else {
            echo "<p>La columna 'tipo_persona' no existe en la tabla.</p>";
        }
        
    } else {
        echo "<p class='error'>La tabla {$tableName} no existe.</p>";
    }
} catch (\Exception $e) {
    echo "<p class='error'>Error al verificar la tabla: " . $e->getMessage() . "</p>";
}

// Verificar e intentar corregir el método documentosPorTipoPersona
echo "<h2>Corrección del Método documentosPorTipoPersona</h2>";

try {
    // Obtener la definición actual del modelo
    $modelPath = __DIR__ . '/../app/Models/CategoriaProveedor.php';
    $modelContent = file_get_contents($modelPath);
    
    echo "<h3>Definición Actual:</h3>";
    echo "<pre>" . htmlspecialchars($modelContent) . "</pre>";
    
    // Determinar el método correcto basado en la estructura de la tabla
    $correctedMethod = '';
    
    if ($tieneAplicaA) {
        $correctedMethod = <<<'CODE'
    // Método para obtener documentos según tipo de persona
    public function documentosPorTipoPersona($tipoPersona = 'ambos')
    {
        return $this->belongsToMany(
            TipoDocumento::class,
            'categoria_documento_requisitos',
            'categoria_id',
            'documento_id'
        )->withPivot('es_obligatorio', 'aplica_a')
         ->wherePivotIn('aplica_a', [$tipoPersona, 'ambos']);
    }
CODE;

        echo "<h3>Método Corregido:</h3>";
        echo "<pre>" . htmlspecialchars($correctedMethod) . "</pre>";
        
        echo "<p>Este método usa la columna 'aplica_a' y una relación many-to-many más directa para obtener los documentos.</p>";
    } elseif ($tieneTipoPersona) {
        $correctedMethod = <<<'CODE'
    // Método para obtener documentos según tipo de persona
    public function documentosPorTipoPersona($tipoPersona = 'moral')
    {
        return $this->belongsToMany(
            TipoDocumento::class,
            'categoria_documento_requisitos',
            'categoria_id',
            'documento_id'
        )->withPivot('es_obligatorio', 'tipo_persona')
         ->wherePivotIn('tipo_persona', [$tipoPersona, 'ambos']);
    }
CODE;

        echo "<h3>Método Corregido:</h3>";
        echo "<pre>" . htmlspecialchars($correctedMethod) . "</pre>";
        
        echo "<p>Este método usa la columna 'tipo_persona' y una relación many-to-many más directa para obtener los documentos.</p>";
    } else {
        echo "<p class='error'>No se pudo determinar la estructura adecuada para el método documentosPorTipoPersona.</p>";
        $correctedMethod = '';
    }
    
    // Verificar si el usuario quiere aplicar la corrección
    if (isset($_GET['apply']) && $_GET['apply'] == 1 && !empty($correctedMethod)) {
        // Buscar el patrón del método actual y reemplazarlo
        $pattern = '/public\s+function\s+documentosPorTipoPersona\s*\([^)]*\)\s*\{[^}]*\}/s';
        
        if (preg_match($pattern, $modelContent)) {
            $newModelContent = preg_replace($pattern, $correctedMethod, $modelContent);
            
            // Crear una copia de seguridad
            $backupPath = $modelPath . '.bak';
            file_put_contents($backupPath, $modelContent);
            
            // Actualizar el archivo
            file_put_contents($modelPath, $newModelContent);
            
            echo "<p class='success'>¡El método ha sido actualizado correctamente! Se ha creado una copia de seguridad en {$backupPath}</p>";
        } else {
            // El método no existe, agregarlo al final de la clase
            $newModelContent = preg_replace('/}(\s*)$/', $correctedMethod . "\n}$1", $modelContent);
            
            // Crear una copia de seguridad
            $backupPath = $modelPath . '.bak';
            file_put_contents($backupPath, $modelContent);
            
            // Actualizar el archivo
            file_put_contents($modelPath, $newModelContent);
            
            echo "<p class='success'>¡El método ha sido añadido correctamente! Se ha creado una copia de seguridad en {$backupPath}</p>";
        }
    } else {
        echo "<p>Si desea aplicar esta corrección, haga clic en el siguiente enlace:</p>";
        echo "<p><a href='?apply=1' style='padding: 8px 15px; background: #4CAF50; color: white; text-decoration: none;'>Aplicar Corrección</a></p>";
    }
} catch (\Exception $e) {
    echo "<p class='error'>Error: " . $e->getMessage() . "</p>";
}

echo "</body>
</html>";
