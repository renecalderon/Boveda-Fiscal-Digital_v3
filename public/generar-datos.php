<?php
/**
 * Script para generar datos de prueba para la relación entre categorías y documentos
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Verificar si es una solicitud POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: test-logs.php');
    exit;
}

// Configuración HTML
echo '<!DOCTYPE html>
<html>
<head>
    <title>Generación de Datos de Prueba</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; line-height: 1.6; }
        h1, h2, h3 { color: #333; }
        pre { background: #f5f5f5; padding: 10px; border-radius: 5px; overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        tr:nth-child(even) { background-color: #f9f9f9; }
        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
        .info { color: blue; }
        .code-block { background: #f5f5f5; padding: 10px; border-radius: 5px; font-family: monospace; white-space: pre-wrap; }
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
        }
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
        .alert-info {
            color: #0c5460;
            background-color: #d1ecf1;
            border-color: #bee5eb;
        }
        .btn {
            display: inline-block;
            font-weight: 400;
            text-align: center;
            white-space: nowrap;
            vertical-align: middle;
            user-select: none;
            border: 1px solid transparent;
            padding: 0.375rem 0.75rem;
            font-size: 1rem;
            line-height: 1.5;
            border-radius: 0.25rem;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary {
            color: #fff;
            background-color: #007bff;
            border-color: #007bff;
        }
        .btn-secondary {
            color: #fff;
            background-color: #6c757d;
            border-color: #6c757d;
        }
    </style>
</head>
<body>
<h1>Generación de Datos de Prueba</h1>';

try {
    // Obtener los parámetros del formulario
    $categoriaId = isset($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : 0;
    $documentoId = isset($_POST['documento_id']) ? (int)$_POST['documento_id'] : 0;
    $esObligatorio = isset($_POST['obligatorio']) ? 1 : 0;
    $aplicaA = isset($_POST['aplica_a']) ? $_POST['aplica_a'] : 'ambos';
    
    // Verificar que los IDs existan
    $categoriaExiste = DB::table('categorias_proveedores')->where('id', $categoriaId)->exists();
    $documentoExiste = DB::table('tipo_documentos')->where('id', $documentoId)->exists();
    
    if (!$categoriaExiste) {
        throw new Exception("La categoría con ID {$categoriaId} no existe en la base de datos.");
    }
    
    if (!$documentoExiste) {
        throw new Exception("El documento con ID {$documentoId} no existe en la base de datos.");
    }
    
    // Verificar si la relación ya existe
    $relacionExiste = DB::table('categoria_documento_requisitos')
        ->where('categoria_id', $categoriaId)
        ->where('documento_id', $documentoId)
        ->exists();
    
    if ($relacionExiste) {
        echo '<div class="alert alert-info">';
        echo '<h2>La relación ya existe</h2>';
        echo '<p>Ya existe un registro que asocia la categoría con ID ' . $categoriaId . ' y el documento con ID ' . $documentoId . '.</p>';
        
        // Obtener el registro existente
        $requisito = DB::table('categoria_documento_requisitos')
            ->where('categoria_id', $categoriaId)
            ->where('documento_id', $documentoId)
            ->first();
            
        echo '<h3>Detalles del registro existente:</h3>';
        echo '<table>';
        echo '<tr><th>Campo</th><th>Valor</th></tr>';
        foreach ((array)$requisito as $campo => $valor) {
            echo '<tr>';
            echo '<td>' . $campo . '</td>';
            echo '<td>' . $valor . '</td>';
            echo '</tr>';
        }
        echo '</table>';
        
        // Ofrecer la opción de actualizar
        echo '<h3>¿Desea actualizar este registro?</h3>';
        echo '<form method="post" action="' . $_SERVER['PHP_SELF'] . '">';
        echo '<input type="hidden" name="categoria_id" value="' . $categoriaId . '">';
        echo '<input type="hidden" name="documento_id" value="' . $documentoId . '">';
        echo '<input type="hidden" name="update" value="1">';
        
        echo '<div style="margin-bottom: 10px;">';
        echo '<label><input type="checkbox" name="obligatorio" value="1" ' . ($requisito->es_obligatorio ? 'checked' : '') . '> Es obligatorio</label>';
        echo '</div>';

        echo '<div style="margin-bottom: 10px;">';
        echo '<label>Aplica a: 
            <select name="aplica_a">
                <option value="ambos" ' . ($requisito->aplica_a == 'ambos' ? 'selected' : '') . '>Ambos</option>
                <option value="fisica" ' . ($requisito->aplica_a == 'fisica' ? 'selected' : '') . '>Persona Física</option>
                <option value="moral" ' . ($requisito->aplica_a == 'moral' ? 'selected' : '') . '>Persona Moral</option>
            </select>
        </label>';
        echo '</div>';
        
        echo '<button type="submit" class="btn btn-primary">Actualizar requisito</button>';
        echo '</form>';
        
        echo '</div>';
    } else if (isset($_POST['update']) && $_POST['update'] == 1) {
        // Actualizar el registro existente
        $actualizado = DB::table('categoria_documento_requisitos')
            ->where('categoria_id', $categoriaId)
            ->where('documento_id', $documentoId)
            ->update([
                'es_obligatorio' => $esObligatorio,
                'aplica_a' => $aplicaA
            ]);
            
        if ($actualizado) {
            echo '<div class="alert alert-success">';
            echo '<h2>Requisito actualizado correctamente</h2>';
            echo '<p>Se ha actualizado la relación entre la categoría con ID ' . $categoriaId . ' y el documento con ID ' . $documentoId . '.</p>';
            
            // Mostrar SQL equivalente
            echo '<h3>SQL equivalente:</h3>';
            echo '<pre class="code-block">';
            echo "UPDATE categoria_documento_requisitos 
SET es_obligatorio = {$esObligatorio}, aplica_a = '{$aplicaA}'
WHERE categoria_id = {$categoriaId} AND documento_id = {$documentoId};";
            echo '</pre>';
            
            echo '</div>';
        } else {
            echo '<div class="alert alert-warning">';
            echo '<h2>No se realizaron cambios</h2>';
            echo '<p>No se actualizó ningún registro. Es posible que los valores fueran idénticos a los existentes.</p>';
            echo '</div>';
        }
    } else {
        // Insertar nuevo registro
        $id = DB::table('categoria_documento_requisitos')->insertGetId([
            'categoria_id' => $categoriaId,
            'documento_id' => $documentoId,
            'es_obligatorio' => $esObligatorio,
            'aplica_a' => $aplicaA
        ]);
        
        if ($id) {
            echo '<div class="alert alert-success">';
            echo '<h2>Requisito creado correctamente</h2>';
            echo '<p>Se ha creado un nuevo requisito con ID ' . $id . ' que asocia la categoría con ID ' . $categoriaId . ' y el documento con ID ' . $documentoId . '.</p>';
            
            // Mostrar detalles
            $categoria = DB::table('categorias_proveedores')->where('id', $categoriaId)->first();
            $documento = DB::table('tipo_documentos')->where('id', $documentoId)->first();
            
            echo '<h3>Detalles:</h3>';
            echo '<ul>';
            echo '<li><strong>Categoría:</strong> ' . ($categoria ? $categoria->nombre : 'ID: ' . $categoriaId) . '</li>';
            echo '<li><strong>Documento:</strong> ' . ($documento ? $documento->nombre : 'ID: ' . $documentoId) . '</li>';
            echo '<li><strong>Es obligatorio:</strong> ' . ($esObligatorio ? 'Sí' : 'No') . '</li>';
            echo '<li><strong>Aplica a:</strong> ' . $aplicaA . '</li>';
            echo '</ul>';
            
            // Mostrar SQL equivalente
            echo '<h3>SQL equivalente:</h3>';
            echo '<pre class="code-block">';
            echo "INSERT INTO categoria_documento_requisitos (categoria_id, documento_id, es_obligatorio, aplica_a)
VALUES ({$categoriaId}, {$documentoId}, {$esObligatorio}, '{$aplicaA}');";
            echo '</pre>';
            
            echo '</div>';
        } else {
            echo '<div class="alert alert-danger">';
            echo '<h2>Error al crear el requisito</h2>';
            echo '<p>No se pudo crear el registro en la base de datos.</p>';
            echo '</div>';
        }
    }
    
    // Mostrar todas las relaciones para esta categoría
    $requisitosCategoria = DB::table('categoria_documento_requisitos as cdr')
        ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
        ->where('cdr.categoria_id', $categoriaId)
        ->select('cdr.*', 'td.nombre as documento_nombre')
        ->get();
        
    echo '<h2>Requisitos para la categoría seleccionada</h2>';
    
    if ($requisitosCategoria->isEmpty()) {
        echo '<p class="warning">No hay requisitos configurados para esta categoría.</p>';
    } else {
        echo '<table>';
        echo '<tr><th>ID</th><th>Documento</th><th>Obligatorio</th><th>Aplica a</th></tr>';
        
        foreach ($requisitosCategoria as $req) {
            echo '<tr>';
            echo '<td>' . $req->id . '</td>';
            echo '<td>' . ($req->documento_nombre ?? 'Documento ID: ' . $req->documento_id) . '</td>';
            echo '<td>' . ($req->es_obligatorio ? 'Sí' : 'No') . '</td>';
            echo '<td>' . ($req->aplica_a ?? 'ambos') . '</td>';
            echo '</tr>';
        }
        
        echo '</table>';
    }
    
} catch (Exception $e) {
    echo '<div class="alert alert-danger">';
    echo '<h2>Error</h2>';
    echo '<p>' . $e->getMessage() . '</p>';
    echo '</div>';
}

// Enlaces de navegación
echo '<div style="margin-top: 20px;">';
echo '<a href="test-logs.php" class="btn btn-secondary">Volver a la herramienta de logs</a> ';
echo '<a href="verificar-tablas.php" class="btn btn-secondary">Ir a verificación de tablas</a> ';
echo '<a href="test-categoria-documentos.php?categoria_id=' . $categoriaId . '" class="btn btn-primary">Probar esta categoría</a>';
echo '</div>';

echo '</body>
</html>';
