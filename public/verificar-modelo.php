<?php
/**
 * Script para verificar si hay algún problema con el modelo CategoriaDocumentoRequisito
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Agregar estilos CSS para mejorar la visualización
echo '<!DOCTYPE html>
<html>
<head>
    <title>Verificación del modelo CategoriaDocumentoRequisito</title>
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
        .code-block { background: #f5f5f5; padding: 10px; border-radius: 5px; font-family: monospace; white-space: pre-wrap; }
    </style>
</head>
<body>';

echo '<h1>Verificación del modelo CategoriaDocumentoRequisito</h1>';

// 1. Verificar la definición de clase
echo '<h2>1. Verificación de la definición de clase</h2>';

try {
    // Intentar encontrar el archivo del modelo
    $modelFiles = glob(__DIR__ . '/../app/Models/CategoriaDocumentoRequisito.php');
    
    if (empty($modelFiles)) {
        echo '<p class="error">No se encontró el archivo del modelo CategoriaDocumentoRequisito.php</p>';
        
        // Buscar en otras ubicaciones potenciales
        $otherLocations = [
            __DIR__ . '/../app/CategoriaDocumentoRequisito.php',
            __DIR__ . '/../app/Models/Categoria/DocumentoRequisito.php',
        ];
        
        foreach ($otherLocations as $location) {
            if (file_exists($location)) {
                echo '<p class="warning">Se encontró un posible archivo de modelo en: ' . $location . '</p>';
            }
        }
    } else {
        $modelFile = $modelFiles[0];
        echo '<p class="success">Archivo del modelo encontrado: ' . $modelFile . '</p>';
        
        // Mostrar el contenido del archivo
        $modelContent = file_get_contents($modelFile);
        echo '<div class="code-block">' . htmlspecialchars($modelContent) . '</div>';
        
        // Verificar si contiene la relación documento
        if (strpos($modelContent, 'documento') !== false && strpos($modelContent, 'belongsTo') !== false) {
            echo '<p class="success">✅ El modelo contiene la definición de la relación "documento".</p>';
        } else {
            echo '<p class="error">❌ No se encontró la definición de la relación "documento" en el modelo.</p>';
        }
    }
} catch (Exception $e) {
    echo '<p class="error">Error al verificar el archivo del modelo: ' . $e->getMessage() . '</p>';
}

// 2. Verificar la tabla en la base de datos
echo '<h2>2. Verificación de la tabla en la base de datos</h2>';

try {
    $tableInfo = DB::select('SHOW COLUMNS FROM categoria_documento_requisitos');
    
    echo '<table>';
    echo '<tr><th>Campo</th><th>Tipo</th><th>Nulo</th><th>Clave</th><th>Default</th><th>Extra</th></tr>';
    
    $hasDocumentoIdColumn = false;
    
    foreach ($tableInfo as $column) {
        echo '<tr>';
        echo '<td>' . $column->Field . '</td>';
        echo '<td>' . $column->Type . '</td>';
        echo '<td>' . $column->Null . '</td>';
        echo '<td>' . $column->Key . '</td>';
        echo '<td>' . $column->Default . '</td>';
        echo '<td>' . $column->Extra . '</td>';
        echo '</tr>';
        
        if ($column->Field === 'documento_id') {
            $hasDocumentoIdColumn = true;
        }
    }
    
    echo '</table>';
    
    if ($hasDocumentoIdColumn) {
        echo '<p class="success">✅ La tabla tiene la columna "documento_id" necesaria para la relación.</p>';
    } else {
        echo '<p class="error">❌ No se encontró la columna "documento_id" en la tabla.</p>';
    }
    
    // Verificar el índice o clave foránea
    $indices = DB::select('SHOW INDEX FROM categoria_documento_requisitos');
    $hasForeignKey = false;
    
    foreach ($indices as $index) {
        if ($index->Column_name === 'documento_id') {
            $hasForeignKey = true;
            break;
        }
    }
    
    if ($hasForeignKey) {
        echo '<p class="success">✅ La columna "documento_id" está indexada.</p>';
    } else {
        echo '<p class="warning">⚠️ La columna "documento_id" no parece tener un índice o clave foránea.</p>';
    }
} catch (Exception $e) {
    echo '<p class="error">Error al verificar la tabla: ' . $e->getMessage() . '</p>';
}

// 3. Verificar registros en la tabla
echo '<h2>3. Registros en la tabla</h2>';

try {
    // Contar registros
    $totalRequisitos = DB::table('categoria_documento_requisitos')->count();
    echo '<p>Total de registros en la tabla: ' . $totalRequisitos . '</p>';
    
    if ($totalRequisitos === 0) {
        echo '<p class="error">❌ La tabla no contiene registros.</p>';
    } else {
        echo '<p class="success">✅ La tabla contiene ' . $totalRequisitos . ' registros.</p>';
        
        // Obtener algunos ejemplos
        $ejemplos = DB::table('categoria_documento_requisitos')->limit(5)->get();
        
        echo '<h3>Ejemplos de registros:</h3>';
        echo '<table>';
        echo '<tr>';
        foreach ((array) $ejemplos[0] as $key => $value) {
            echo '<th>' . $key . '</th>';
        }
        echo '</tr>';
        
        foreach ($ejemplos as $ejemplo) {
            echo '<tr>';
            foreach ((array) $ejemplo as $value) {
                echo '<td>' . $value . '</td>';
            }
            echo '</tr>';
        }
        echo '</table>';
        
        // Verificar documento_id con valores nulos
        $nulos = DB::table('categoria_documento_requisitos')->whereNull('documento_id')->count();
        if ($nulos > 0) {
            echo '<p class="error">❌ Hay ' . $nulos . ' registros con documento_id NULL.</p>';
        } else {
            echo '<p class="success">✅ No hay registros con documento_id NULL.</p>';
        }
        
        // Verificar consistencia con la tabla tipo_documentos
        $documentosInvalidos = DB::table('categoria_documento_requisitos as cdr')
            ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
            ->whereNull('td.id')
            ->count();
            
        if ($documentosInvalidos > 0) {
            echo '<p class="error">❌ Hay ' . $documentosInvalidos . ' registros que referencian documentos inexistentes.</p>';
            
            // Mostrar algunos ejemplos de documentos inválidos
            $ejemplosInvalidos = DB::table('categoria_documento_requisitos as cdr')
                ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
                ->whereNull('td.id')
                ->select('cdr.*')
                ->limit(5)
                ->get();
                
            echo '<h3>Ejemplos de registros con documento_id inválido:</h3>';
            echo '<table>';
            echo '<tr>';
            foreach ((array) $ejemplosInvalidos[0] as $key => $value) {
                echo '<th>' . $key . '</th>';
            }
            echo '</tr>';
            
            foreach ($ejemplosInvalidos as $ejemplo) {
                echo '<tr>';
                foreach ((array) $ejemplo as $value) {
                    echo '<td>' . $value . '</td>';
                }
                echo '</tr>';
            }
            echo '</table>';
        } else {
            echo '<p class="success">✅ Todos los documento_id referencian registros válidos en la tabla tipo_documentos.</p>';
        }
    }
} catch (Exception $e) {
    echo '<p class="error">Error al verificar los registros: ' . $e->getMessage() . '</p>';
}

// 4. Verificar la relación con un ejemplo específico
echo '<h2>4. Prueba de la relación con un caso específico</h2>';

try {
    use App\Models\CategoriaDocumentoRequisito;
    use App\Models\TipoDocumento;
    
    // Buscar un requisito específico
    $categoriaId = isset($_GET['categoria_id']) ? $_GET['categoria_id'] : null;
    
    if ($categoriaId) {
        // Si se proporcionó un ID de categoría, buscar requisitos para esa categoría
        $requisito = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId)->first();
        echo '<p>Buscando requisito para categoría ID: ' . $categoriaId . '</p>';
    } else {
        // De lo contrario, tomar el primero
        $requisito = CategoriaDocumentoRequisito::first();
        echo '<p>Usando el primer requisito encontrado</p>';
    }
    
    if (!$requisito) {
        echo '<p class="error">❌ No se encontró ningún requisito.</p>';
    } else {
        echo '<p class="success">✅ Requisito encontrado con ID: ' . $requisito->id . '</p>';
        
        echo '<h3>Datos del requisito:</h3>';
        echo '<pre>' . print_r($requisito->toArray(), true) . '</pre>';
        
        // Intentar cargar la relación documento
        echo '<h3>Intentando cargar relación documento:</h3>';
        
        // Método 1: Propiedad directa (por si está eager loaded)
        $tieneDocumentoDirecto = isset($requisito->documento);
        echo '<p>Tiene documento (acceso directo): ' . ($tieneDocumentoDirecto ? 'Sí' : 'No') . '</p>';
        
        // Método 2: Cargar la relación explícitamente
        $requisito->load('documento');
        $tieneDocumentoCargado = isset($requisito->documento);
        echo '<p>Tiene documento (después de load()): ' . ($tieneDocumentoCargado ? 'Sí' : 'No') . '</p>';
        
        if ($tieneDocumentoCargado) {
            echo '<h3>Datos del documento relacionado:</h3>';
            echo '<pre>' . print_r($requisito->documento->toArray(), true) . '</pre>';
        } else {
            // Verificar si el documento existe directamente
            $documento = TipoDocumento::find($requisito->documento_id);
            
            if ($documento) {
                echo '<p class="warning">⚠️ El documento existe en la base de datos, pero la relación no funciona correctamente.</p>';
                echo '<h3>Datos del documento encontrado manualmente:</h3>';
                echo '<pre>' . print_r($documento->toArray(), true) . '</pre>';
                
                echo '<p class="error">Esto indica un problema con la definición de la relación en el modelo.</p>';
            } else {
                echo '<p class="error">❌ El documento con ID ' . $requisito->documento_id . ' no existe en la tabla tipo_documentos.</p>';
            }
        }
    }
} catch (Exception $e) {
    echo '<p class="error">Error al verificar la relación: ' . $e->getMessage() . '</p>';
    echo '<pre>' . $e->getTraceAsString() . '</pre>';
}

// 5. Consulta para verificar categoría específica
echo '<h2>5. Consulta para categoría específica</h2>';

echo '<form method="get" action="">
    <label for="categoria_id">ID de la categoría a verificar:</label>
    <input type="number" name="categoria_id" id="categoria_id" value="' . (isset($_GET['categoria_id']) ? $_GET['categoria_id'] : '1') . '">
    <button type="submit">Verificar</button>
</form>';

if (isset($_GET['categoria_id'])) {
    try {
        $categoriaId = $_GET['categoria_id'];
        
        // Verificar si la categoría existe
        $categoria = DB::table('categorias_proveedores')->where('id', $categoriaId)->first();
        
        if (!$categoria) {
            echo '<p class="error">❌ La categoría con ID ' . $categoriaId . ' no existe.</p>';
        } else {
            echo '<p class="success">✅ Categoría encontrada: ' . $categoria->nombre . ' (ID: ' . $categoria->id . ')</p>';
            
            // Contar requisitos para esta categoría
            $requisitosCount = DB::table('categoria_documento_requisitos')->where('categoria_id', $categoriaId)->count();
            
            if ($requisitosCount === 0) {
                echo '<p class="error">❌ No hay requisitos configurados para esta categoría.</p>';
                
                // Proponer solución
                echo '<div style="background-color:#fff3cd;padding:15px;border-left:4px solid #ffc107;margin:15px 0;">';
                echo '<h3 style="margin-top:0">Solución propuesta</h3>';
                echo '<p>Para que los documentos se muestren, necesitas configurar requisitos para esta categoría.</p>';
                echo '<p>Inserta registros en la tabla <code>categoria_documento_requisitos</code> con los siguientes campos:</p>';
                echo '<ul>';
                echo '<li><strong>categoria_id</strong>: ' . $categoriaId . ' (el ID de esta categoría)</li>';
                echo '<li><strong>documento_id</strong>: El ID del documento que deseas asociar</li>';
                echo '<li><strong>es_obligatorio</strong>: Indica si el documento es obligatorio (1) o no (0)</li>';
                echo '<li><strong>aplica_a</strong>: Indica si aplica a "fisica", "moral" o "ambos"</li>';
                echo '</ul>';
                
                // Mostrar documentos disponibles
                $documentos = DB::table('tipo_documentos')->get();
                if ($documentos->isEmpty()) {
                    echo '<p>No hay documentos disponibles en la tabla tipo_documentos. Primero debes crear algunos documentos.</p>';
                } else {
                    echo '<p>Documentos disponibles para asociar:</p>';
                    echo '<table style="width:100%;border-collapse:collapse;">';
                    echo '<tr><th>ID</th><th>Nombre</th></tr>';
                    
                    foreach ($documentos as $documento) {
                        echo '<tr>';
                        echo '<td>' . $documento->id . '</td>';
                        echo '<td>' . $documento->nombre . '</td>';
                        echo '</tr>';
                    }
                    
                    echo '</table>';
                }
                
                echo '</div>';
            } else {
                echo '<p class="success">✅ La categoría tiene ' . $requisitosCount . ' requisitos configurados.</p>';
                
                // Mostrar los requisitos
                $requisitos = DB::table('categoria_documento_requisitos as cdr')
                    ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
                    ->where('cdr.categoria_id', $categoriaId)
                    ->select('cdr.*', 'td.nombre as documento_nombre')
                    ->get();
                
                echo '<h3>Requisitos para esta categoría:</h3>';
                echo '<table>';
                echo '<tr><th>ID</th><th>Documento ID</th><th>Nombre Documento</th><th>Obligatorio</th><th>Aplica a</th></tr>';
                
                foreach ($requisitos as $req) {
                    echo '<tr>';
                    echo '<td>' . $req->id . '</td>';
                    echo '<td>' . $req->documento_id . '</td>';
                    echo '<td>' . ($req->documento_nombre ?? '<span style="color:red">No encontrado</span>') . '</td>';
                    echo '<td>' . ($req->es_obligatorio ? 'Sí' : 'No') . '</td>';
                    echo '<td>' . ($req->aplica_a ?? 'ambos') . '</td>';
                    echo '</tr>';
                }
                
                echo '</table>';
            }
        }
    } catch (Exception $e) {
        echo '<p class="error">Error al verificar la categoría: ' . $e->getMessage() . '</p>';
    }
}

echo '<h2>6. Herramientas adicionales</h2>';
echo '<p><a href="test-verificar-relaciones.php" style="padding:10px;background:#007bff;color:white;text-decoration:none;border-radius:5px;display:inline-block;margin:5px;">Verificar relaciones</a>';
echo '<a href="test-categoria-documentos.php" style="padding:10px;background:#28a745;color:white;text-decoration:none;border-radius:5px;display:inline-block;margin:5px;">Diagnosticar categoría específica</a>';
echo '<a href="test-diagnostico-completo.php" style="padding:10px;background:#6c757d;color:white;text-decoration:none;border-radius:5px;display:inline-block;margin:5px;">Diagnóstico completo</a></p>';

echo '</body></html>';
