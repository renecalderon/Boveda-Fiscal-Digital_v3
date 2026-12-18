<?php
/**
 * Script para verificar la integridad de datos entre todas las tablas relevantes
 * para el problema de documentos y categorías de proveedores.
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Agregar estilos CSS para mejorar la visualización
echo '<!DOCTYPE html>
<html>
<head>
    <title>Verificación de Integridad de Datos</title>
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
        .solution-box {
            background-color: #e7f3fe;
            border-left: 4px solid #2196F3;
            padding: 15px;
            margin: 15px 0;
        }
        .nav-tabs {
            display: flex;
            list-style: none;
            padding: 0;
            margin: 0 0 20px 0;
            border-bottom: 1px solid #ccc;
        }
        .nav-tabs li {
            margin-right: 5px;
        }
        .nav-tabs a {
            display: block;
            padding: 8px 15px;
            text-decoration: none;
            color: #333;
            border: 1px solid #ccc;
            border-bottom: none;
            border-radius: 5px 5px 0 0;
            background: #f9f9f9;
        }
        .nav-tabs a.active {
            background: #fff;
            border-bottom: 1px solid #fff;
            margin-bottom: -1px;
            font-weight: bold;
        }
        .tab-content {
            display: none;
            padding: 15px;
            border: 1px solid #ccc;
            border-top: none;
        }
        .tab-content.active {
            display: block;
        }
    </style>
</head>
<body>';

echo '<h1>Verificación de Integridad de Datos para Documentos de Proveedores</h1>';

echo '<ul class="nav-tabs" id="myTabs">
    <li><a href="#tab-overview" class="active">Resumen</a></li>
    <li><a href="#tab-categorias">Categorías</a></li>
    <li><a href="#tab-documentos">Documentos</a></li>
    <li><a href="#tab-requisitos">Requisitos</a></li>
    <li><a href="#tab-relaciones">Relaciones</a></li>
    <li><a href="#tab-solucion">Solución</a></li>
</ul>

<div id="tab-overview" class="tab-content active">
    <h2>Resumen del Sistema</h2>';

// Contar registros en las tablas principales
$tablasResumen = [
    'categorias_proveedores' => 'Categorías de proveedores',
    'tipo_documentos' => 'Tipos de documentos',
    'categoria_documento_requisitos' => 'Requisitos de documentos por categoría',
    'documentos' => 'Documentos subidos',
    'proveedores' => 'Proveedores'
];

echo '<table>';
echo '<tr><th>Tabla</th><th>Descripción</th><th>Registros</th></tr>';

$erroresEncontrados = [];
$advertenciasEncontradas = [];

foreach ($tablasResumen as $tabla => $descripcion) {
    try {
        $count = DB::table($tabla)->count();
        echo '<tr>';
        echo '<td>' . $tabla . '</td>';
        echo '<td>' . $descripcion . '</td>';
        echo '<td>' . $count . '</td>';
        echo '</tr>';
        
        // Verificar si hay pocos o ningún registro
        if ($count == 0) {
            $erroresEncontrados[] = "La tabla '{$tabla}' no tiene registros.";
        } elseif ($count < 3 && in_array($tabla, ['categorias_proveedores', 'tipo_documentos'])) {
            $advertenciasEncontradas[] = "La tabla '{$tabla}' tiene muy pocos registros ({$count}).";
        }
    } catch (Exception $e) {
        echo '<tr>';
        echo '<td>' . $tabla . '</td>';
        echo '<td>' . $descripcion . '</td>';
        echo '<td class="error">Error: ' . $e->getMessage() . '</td>';
        echo '</tr>';
        
        $erroresEncontrados[] = "Error al acceder a la tabla '{$tabla}': " . $e->getMessage();
    }
}

echo '</table>';

// Mostrar diagnóstico rápido
echo '<h3>Diagnóstico Rápido</h3>';

if (!empty($erroresEncontrados)) {
    echo '<div class="error">';
    echo '<p><strong>⚠️ Se encontraron los siguientes problemas:</strong></p>';
    echo '<ul>';
    foreach ($erroresEncontrados as $error) {
        echo '<li>' . $error . '</li>';
    }
    echo '</ul>';
    echo '</div>';
} else if (!empty($advertenciasEncontradas)) {
    echo '<div class="warning">';
    echo '<p><strong>⚠️ Se encontraron las siguientes advertencias:</strong></p>';
    echo '<ul>';
    foreach ($advertenciasEncontradas as $advertencia) {
        echo '<li>' . $advertencia . '</li>';
    }
    echo '</ul>';
    echo '</div>';
} else {
    echo '<p class="success">✅ No se detectaron problemas evidentes en las tablas principales.</p>';
}

// Verificar relaciones críticas
try {
    $requisitosSinDocumentos = DB::table('categoria_documento_requisitos as cdr')
        ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
        ->whereNull('td.id')
        ->count();
        
    if ($requisitosSinDocumentos > 0) {
        echo '<p class="error">❌ Se encontraron ' . $requisitosSinDocumentos . ' requisitos que apuntan a documentos inexistentes.</p>';
    } else {
        echo '<p class="success">✅ Todos los requisitos apuntan a documentos válidos.</p>';
    }
    
    $categoriasConRequisitos = DB::table('categoria_documento_requisitos')
        ->select('categoria_id')
        ->distinct()
        ->count();
    
    $totalCategorias = DB::table('categorias_proveedores')->count();
    
    if ($categoriasConRequisitos < $totalCategorias) {
        echo '<p class="error">❌ Hay ' . ($totalCategorias - $categoriasConRequisitos) . ' categorías sin requisitos de documentos.</p>';
    } else {
        echo '<p class="success">✅ Todas las categorías tienen al menos un requisito de documento.</p>';
    }
} catch (Exception $e) {
    echo '<p class="error">Error al verificar relaciones: ' . $e->getMessage() . '</p>';
}

echo '</div>';

// TAB CATEGORÍAS
echo '<div id="tab-categorias" class="tab-content">
    <h2>Categorías de Proveedores</h2>';

try {
    $categorias = DB::table('categorias_proveedores')->get();
    
    if ($categorias->isEmpty()) {
        echo '<p class="error">No hay categorías de proveedores definidas en el sistema.</p>';
    } else {
        echo '<table>';
        echo '<tr><th>ID</th><th>Nombre</th><th>Descripción</th><th>Requisitos</th></tr>';
        
        foreach ($categorias as $categoria) {
            $numRequisitos = DB::table('categoria_documento_requisitos')
                ->where('categoria_id', $categoria->id)
                ->count();
                
            $clase = $numRequisitos > 0 ? 'success' : 'error';
            
            echo '<tr>';
            echo '<td>' . $categoria->id . '</td>';
            echo '<td>' . $categoria->nombre . '</td>';
            echo '<td>' . ($categoria->descripcion ?? '-') . '</td>';
            echo '<td class="' . $clase . '">' . $numRequisitos . '</td>';
            echo '</tr>';
        }
        
        echo '</table>';
    }
} catch (Exception $e) {
    echo '<p class="error">Error al cargar las categorías: ' . $e->getMessage() . '</p>';
}

echo '</div>';

// TAB DOCUMENTOS
echo '<div id="tab-documentos" class="tab-content">
    <h2>Tipos de Documentos</h2>';

try {
    $documentos = DB::table('tipo_documentos')->get();
    
    if ($documentos->isEmpty()) {
        echo '<p class="error">No hay tipos de documentos definidos en el sistema.</p>';
    } else {
        echo '<table>';
        echo '<tr><th>ID</th><th>Nombre</th><th>Asociado a Categorías</th></tr>';
        
        foreach ($documentos as $documento) {
            $numAsociaciones = DB::table('categoria_documento_requisitos')
                ->where('documento_id', $documento->id)
                ->count();
                
            $clase = $numAsociaciones > 0 ? 'success' : 'warning';
            
            echo '<tr>';
            echo '<td>' . $documento->id . '</td>';
            echo '<td>' . $documento->nombre . '</td>';
            echo '<td class="' . $clase . '">' . $numAsociaciones . '</td>';
            echo '</tr>';
        }
        
        echo '</table>';
    }
} catch (Exception $e) {
    echo '<p class="error">Error al cargar los documentos: ' . $e->getMessage() . '</p>';
}

echo '</div>';

// TAB REQUISITOS
echo '<div id="tab-requisitos" class="tab-content">
    <h2>Requisitos de Documentos por Categoría</h2>';

try {
    $requisitos = DB::table('categoria_documento_requisitos as cdr')
        ->leftJoin('categorias_proveedores as cp', 'cdr.categoria_id', '=', 'cp.id')
        ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
        ->select('cdr.*', 'cp.nombre as categoria_nombre', 'td.nombre as documento_nombre')
        ->get();
    
    if ($requisitos->isEmpty()) {
        echo '<p class="error">No hay requisitos de documentos definidos en el sistema.</p>';
    } else {
        echo '<table>';
        echo '<tr><th>ID</th><th>Categoría</th><th>Documento</th><th>Obligatorio</th><th>Aplica a</th><th>Estado</th></tr>';
        
        foreach ($requisitos as $requisito) {
            $estado = 'success';
            $estadoTexto = 'OK';
            
            if (!$requisito->categoria_nombre) {
                $estado = 'error';
                $estadoTexto = 'Categoría no existe';
            } else if (!$requisito->documento_nombre) {
                $estado = 'error';
                $estadoTexto = 'Documento no existe';
            }
            
            echo '<tr>';
            echo '<td>' . $requisito->id . '</td>';
            echo '<td>' . ($requisito->categoria_nombre ?? '<span class="error">ID: ' . $requisito->categoria_id . '</span>') . '</td>';
            echo '<td>' . ($requisito->documento_nombre ?? '<span class="error">ID: ' . $requisito->documento_id . '</span>') . '</td>';
            echo '<td>' . ($requisito->es_obligatorio ? 'Sí' : 'No') . '</td>';
            echo '<td>' . ($requisito->aplica_a ?? 'ambos') . '</td>';
            echo '<td class="' . $estado . '">' . $estadoTexto . '</td>';
            echo '</tr>';
        }
        
        echo '</table>';
    }
    
    // Buscar categorías sin requisitos
    $categoriasIds = DB::table('categorias_proveedores')->pluck('id')->toArray();
    $categoriasConRequisitos = DB::table('categoria_documento_requisitos')->select('categoria_id')->distinct()->pluck('categoria_id')->toArray();
    $categoriasSinRequisitos = array_diff($categoriasIds, $categoriasConRequisitos);
    
    if (!empty($categoriasSinRequisitos)) {
        echo '<h3 class="error">Categorías sin requisitos de documentos:</h3>';
        echo '<ul>';
        
        foreach ($categoriasSinRequisitos as $categoriaId) {
            $categoria = DB::table('categorias_proveedores')->where('id', $categoriaId)->first();
            if ($categoria) {
                echo '<li>ID: ' . $categoriaId . ' - ' . $categoria->nombre . '</li>';
            } else {
                echo '<li>ID: ' . $categoriaId . ' (categoría no encontrada)</li>';
            }
        }
        
        echo '</ul>';
    }
} catch (Exception $e) {
    echo '<p class="error">Error al cargar los requisitos: ' . $e->getMessage() . '</p>';
}

echo '</div>';

// TAB RELACIONES
echo '<div id="tab-relaciones" class="tab-content">
    <h2>Análisis de Relaciones</h2>';

try {
    // Verificar estructura de la tabla categoria_documento_requisitos
    echo '<h3>Estructura de la tabla categoria_documento_requisitos</h3>';
    
    $estructura = DB::select('DESCRIBE categoria_documento_requisitos');
    echo '<table>';
    echo '<tr><th>Campo</th><th>Tipo</th><th>Nulo</th><th>Llave</th><th>Predeterminado</th><th>Extra</th></tr>';
    
    $tieneCategoriaId = false;
    $tieneDocumentoId = false;
    
    foreach ($estructura as $campo) {
        echo '<tr>';
        echo '<td>' . $campo->Field . '</td>';
        echo '<td>' . $campo->Type . '</td>';
        echo '<td>' . $campo->Null . '</td>';
        echo '<td>' . $campo->Key . '</td>';
        echo '<td>' . $campo->Default . '</td>';
        echo '<td>' . $campo->Extra . '</td>';
        echo '</tr>';
        
        if ($campo->Field === 'categoria_id') {
            $tieneCategoriaId = true;
        }
        if ($campo->Field === 'documento_id') {
            $tieneDocumentoId = true;
        }
    }
    
    echo '</table>';
    
    if (!$tieneCategoriaId) {
        echo '<p class="error">❌ La tabla no tiene el campo categoria_id!</p>';
    }
    if (!$tieneDocumentoId) {
        echo '<p class="error">❌ La tabla no tiene el campo documento_id!</p>';
    }
    
    // Verificar modelo CategoriaDocumentoRequisito
    echo '<h3>Verificación del modelo CategoriaDocumentoRequisito</h3>';
    
    $modelPath = app_path('Models/CategoriaDocumentoRequisito.php');
    if (!file_exists($modelPath)) {
        $modelPath = app_path('CategoriaDocumentoRequisito.php');
    }
    
    if (!file_exists($modelPath)) {
        echo '<p class="error">❌ No se encontró el modelo CategoriaDocumentoRequisito.</p>';
        
        // Buscar en el directorio de modelos recursivamente
        $modelFiles = glob(app_path('Models/*.php'));
        $encontrado = false;
        
        foreach ($modelFiles as $file) {
            $content = file_get_contents($file);
            if (strpos($content, 'class CategoriaDocumentoRequisito') !== false) {
                echo '<p class="warning">⚠️ Se encontró una posible definición de la clase en: ' . $file . '</p>';
                $modelPath = $file;
                $encontrado = true;
                break;
            }
        }
        
        if (!$encontrado) {
            echo '<p class="error">❌ No se encontró ninguna definición de la clase CategoriaDocumentoRequisito.</p>';
        }
    }
    
    if (file_exists($modelPath)) {
        $modelContent = file_get_contents($modelPath);
        echo '<pre class="code-block">' . htmlspecialchars($modelContent) . '</pre>';
        
        // Analizar el contenido para verificar relaciones
        $tieneRelacionDocumento = strpos($modelContent, 'public function documento') !== false;
        $tieneRelacionCategoria = strpos($modelContent, 'public function categoria') !== false;
        
        echo '<p>Relación con documento: ' . ($tieneRelacionDocumento ? '<span class="success">Definida</span>' : '<span class="error">No definida</span>') . '</p>';
        echo '<p>Relación con categoría: ' . ($tieneRelacionCategoria ? '<span class="success">Definida</span>' : '<span class="error">No definida</span>') . '</p>';
    }
    
    // Analizar modelo TipoDocumento
    echo '<h3>Verificación del modelo TipoDocumento</h3>';
    
    $modelPath = app_path('Models/TipoDocumento.php');
    if (!file_exists($modelPath)) {
        $modelPath = app_path('TipoDocumento.php');
    }
    
    if (file_exists($modelPath)) {
        $modelContent = file_get_contents($modelPath);
        echo '<pre class="code-block">' . htmlspecialchars($modelContent) . '</pre>';
        
        // Analizar el contenido para verificar relaciones
        $tieneRelacionRequisitos = strpos($modelContent, 'public function requisitos') !== false || 
                                  strpos($modelContent, 'public function categoriaDocumentoRequisitos') !== false;
        
        echo '<p>Relación con requisitos: ' . ($tieneRelacionRequisitos ? '<span class="success">Definida</span>' : '<span class="warning">No definida</span>') . '</p>';
    } else {
        echo '<p class="error">❌ No se encontró el modelo TipoDocumento.</p>';
    }
    
    // Verificar relación con la categoría
    echo '<h3>Verificación del modelo CategoriaProveedor</h3>';
    
    $modelPath = app_path('Models/CategoriaProveedor.php');
    if (!file_exists($modelPath)) {
        $modelPath = app_path('CategoriaProveedor.php');
    }
    
    if (file_exists($modelPath)) {
        $modelContent = file_get_contents($modelPath);
        echo '<pre class="code-block">' . htmlspecialchars($modelContent) . '</pre>';
        
        // Analizar el contenido para verificar relaciones
        $tieneRelacionRequisitos = strpos($modelContent, 'public function requisitos') !== false || 
                                  strpos($modelContent, 'public function documentos') !== false ||
                                  strpos($modelContent, 'public function documentoRequisitos') !== false;
        
        echo '<p>Relación con requisitos de documentos: ' . ($tieneRelacionRequisitos ? '<span class="success">Definida</span>' : '<span class="warning">No definida</span>') . '</p>';
    } else {
        echo '<p class="error">❌ No se encontró el modelo CategoriaProveedor.</p>';
    }
} catch (Exception $e) {
    echo '<p class="error">Error al analizar relaciones: ' . $e->getMessage() . '</p>';
}

echo '</div>';

// TAB SOLUCIÓN
echo '<div id="tab-solucion" class="tab-content">
    <h2>Posibles Soluciones</h2>';

echo '<div class="solution-box">';
echo '<h3>1. Verificar datos para categorías específicas</h3>';

echo '<form method="get" action="">
    <label for="categoria_id">Selecciona una categoría para verificar:</label>
    <select name="categoria_id" id="categoria_id">';

try {
    $categorias = DB::table('categorias_proveedores')->get();
    foreach ($categorias as $categoria) {
        $selected = (isset($_GET['categoria_id']) && $_GET['categoria_id'] == $categoria->id) ? 'selected' : '';
        echo '<option value="' . $categoria->id . '" ' . $selected . '>' . $categoria->nombre . '</option>';
    }
} catch (Exception $e) {
    echo '<option value="">Error: ' . $e->getMessage() . '</option>';
}

echo '</select>
    <button type="submit">Verificar</button>
</form>';

if (isset($_GET['categoria_id'])) {
    $categoriaId = $_GET['categoria_id'];
    
    try {
        $categoria = DB::table('categorias_proveedores')->where('id', $categoriaId)->first();
        
        if (!$categoria) {
            echo '<p class="error">La categoría seleccionada no existe.</p>';
        } else {
            echo '<h4>Resultados para la categoría: ' . $categoria->nombre . ' (ID: ' . $categoriaId . ')</h4>';
            
            $requisitos = DB::table('categoria_documento_requisitos as cdr')
                ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
                ->where('cdr.categoria_id', $categoriaId)
                ->select('cdr.*', 'td.nombre as documento_nombre')
                ->get();
                
            if ($requisitos->isEmpty()) {
                echo '<p class="error">❌ Esta categoría no tiene requisitos de documentos configurados.</p>';
                
                // Generar SQL para agregar requisitos
                $documentos = DB::table('tipo_documentos')->get();
                
                if (!$documentos->isEmpty()) {
                    echo '<h4>Script para agregar requisitos:</h4>';
                    echo '<pre class="code-block">';
                    
                    foreach ($documentos as $index => $doc) {
                        if ($index < 5) { // Limitar a 5 documentos como ejemplo
                            echo "INSERT INTO categoria_documento_requisitos (categoria_id, documento_id, es_obligatorio, aplica_a) 
VALUES ({$categoriaId}, {$doc->id}, 1, 'ambos');\n";
                        }
                    }
                    
                    echo '</pre>';
                }
            } else {
                echo '<p class="success">✅ La categoría tiene ' . count($requisitos) . ' requisitos configurados.</p>';
                
                echo '<table>';
                echo '<tr><th>ID</th><th>Documento</th><th>Obligatorio</th><th>Aplica a</th></tr>';
                
                foreach ($requisitos as $req) {
                    echo '<tr>';
                    echo '<td>' . $req->id . '</td>';
                    echo '<td>' . ($req->documento_nombre ?? '<span class="error">Documento ID: ' . $req->documento_id . ' (no existe)</span>') . '</td>';
                    echo '<td>' . ($req->es_obligatorio ? 'Sí' : 'No') . '</td>';
                    echo '<td>' . ($req->aplica_a ?? 'ambos') . '</td>';
                    echo '</tr>';
                }
                
                echo '</table>';
            }
            
            // Verificar código del controlador
            echo '<h4>Verificación del controlador</h4>';
            
            $controllerPath = app_path('Http/Controllers/ProveedorController.php');
            
            if (file_exists($controllerPath)) {
                $controllerContent = file_get_contents($controllerPath);
                
                // Buscar el método getDocumentosPorCategoria
                if (preg_match('/public\s+function\s+getDocumentosPorCategoria\s*\([^)]*\).*?{(.*?)}/s', $controllerContent, $matches)) {
                    echo '<p class="success">✅ Se encontró el método getDocumentosPorCategoria en el controlador.</p>';
                    
                    // Extraer el contenido del método
                    $metodoContent = $matches[1];
                    
                    // Verificar si utiliza with('documento')
                    if (strpos($metodoContent, 'with(\'documento\')') !== false || strpos($metodoContent, 'with("documento")') !== false) {
                        echo '<p class="success">✅ El método utiliza eager loading para la relación documento.</p>';
                    } else {
                        echo '<p class="warning">⚠️ El método no parece utilizar eager loading para la relación documento.</p>';
                    }
                    
                    echo '<pre class="code-block">' . htmlspecialchars(trim($matches[0])) . '</pre>';
                } else {
                    echo '<p class="error">❌ No se encontró el método getDocumentosPorCategoria en el controlador.</p>';
                }
            } else {
                echo '<p class="error">❌ No se encontró el archivo del controlador.</p>';
            }
        }
    } catch (Exception $e) {
        echo '<p class="error">Error al verificar la categoría: ' . $e->getMessage() . '</p>';
    }
}

echo '</div>';

// Solución 2: Corrección de modelos
echo '<div class="solution-box">';
echo '<h3>2. Corrección del modelo CategoriaDocumentoRequisito</h3>';

echo '<p>Si el modelo no tiene la relación correctamente definida, puedes agregarla con el siguiente código:</p>';

echo '<pre class="code-block">
// En el modelo CategoriaDocumentoRequisito.php

/**
 * Obtiene el tipo de documento asociado con este requisito.
 */
public function documento()
{
    return $this->belongsTo(\'App\\Models\\TipoDocumento\', \'documento_id\');
}

/**
 * Obtiene la categoría asociada con este requisito.
 */
public function categoria()
{
    return $this->belongsTo(\'App\\Models\\CategoriaProveedor\', \'categoria_id\');
}
</pre>';

echo '</div>';

// Solución 3: Corrección del controlador
echo '<div class="solution-box">';
echo '<h3>3. Corrección del método getDocumentosPorCategoria</h3>';

echo '<p>Asegúrate de que el método en el controlador esté cargando correctamente la relación documento:</p>';

echo '<pre class="code-block">
public function getDocumentosPorCategoria(Request $request)
{
    try {
        $categoriaId = $request->get(\'categoria_id\');
        $tipoPersona = $request->get(\'tipo_persona\');

        // Registrar los parámetros recibidos para diagnóstico
        \Log::info("getDocumentosPorCategoria: categoría=$categoriaId, tipo_persona=$tipoPersona");
        
        // Obtener la categoría 
        $categoria = CategoriaProveedor::find($categoriaId);
        if (!$categoria) {
            \Log::error("Categoría no encontrada: $categoriaId");
            return response()->json([\'error\' => \'Categoría no encontrada\'], 404);
        }
        
        // Consultar los requisitos con eager loading de la relación documento
        $requisitos = CategoriaDocumentoRequisito::with(\'documento\')
            ->where(\'categoria_id\', $categoriaId);
            
        // Filtrar por tipo de persona si se especifica
        if ($tipoPersona) {
            $requisitos->where(function($query) use ($tipoPersona) {
                $query->where(\'aplica_a\', $tipoPersona)
                      ->orWhere(\'aplica_a\', \'ambos\')
                      ->orWhereNull(\'aplica_a\');
            });
        }
        
        $requisitos = $requisitos->get();
        
        // Registrar cantidad de resultados
        \Log::info("Requisitos encontrados: " . $requisitos->count());
        
        // Verificar si todos los requisitos tienen documento asociado
        foreach ($requisitos as $req) {
            if (!$req->documento) {
                \Log::warning("Requisito ID {$req->id} no tiene documento asociado (documento_id: {$req->documento_id})");
            }
        }
        
        return view(\'proveedores.partials.documentos\', [
            \'requisitos\' => $requisitos,
            \'debug\' => true
        ])->render();
    } catch (\Exception $e) {
        \Log::error("Error en getDocumentosPorCategoria: " . $e->getMessage() . "\\n" . $e->getTraceAsString());
        return response()->json([\'error\' => $e->getMessage()], 500);
    }
}
</pre>';

echo '</div>';

// Solución 4: Verificar vista parcial
echo '<div class="solution-box">';
echo '<h3>4. Corrección de la vista parcial documentos.blade.php</h3>';

echo '<p>Asegúrate de que la vista parcial acceda correctamente a los datos de los documentos:</p>';

echo '<pre class="code-block">
{{-- resources/views/proveedores/partials/documentos.blade.php --}}
@if(isset($debug) && $debug)
    <div style="background: #f5f5f5; padding: 10px; margin-bottom: 15px; border-radius: 5px;">
        <h5>Diagnóstico:</h5>
        <p>Requisitos cargados: {{ $requisitos->count() }}</p>
        @foreach($requisitos as $req)
            <div>
                - ID: {{ $req->id }}, 
                Documento ID: {{ $req->documento_id }}, 
                Documento: {{ $req->documento ? $req->documento->nombre : \'NO ENCONTRADO\' }}
            </div>
        @endforeach
    </div>
@endif

@if($requisitos->count() > 0)
    <div class="row">
        @foreach($requisitos as $requisito)
            @if($requisito->documento)
                <div class="col-md-6 mb-3">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">{{ $requisito->documento->nombre }}</h5>
                            <p class="card-text">
                                @if($requisito->es_obligatorio)
                                    <span class="badge bg-danger">Obligatorio</span>
                                @else
                                    <span class="badge bg-secondary">Opcional</span>
                                @endif
                            </p>
                            <div class="form-group">
                                <input type="file" class="form-control" name="documentos[{{ $requisito->documento->id }}]" 
                                    {{ $requisito->es_obligatorio ? \'required\' : \'\' }}>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="col-md-6 mb-3">
                    <div class="card bg-warning">
                        <div class="card-body">
                            <h5 class="card-title">Error: Documento no encontrado</h5>
                            <p>ID requisito: {{ $requisito->id }}, Documento ID: {{ $requisito->documento_id }}</p>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@else
    <div class="alert alert-warning">
        No hay documentos requeridos para esta categoría.
    </div>
@endif
</pre>';

echo '</div>';

echo '</div>';

// Agregar JavaScript para la navegación por pestañas
echo '<script>
document.addEventListener("DOMContentLoaded", function() {
    const tabs = document.querySelectorAll(".nav-tabs a");
    
    tabs.forEach(function(tab) {
        tab.addEventListener("click", function(e) {
            e.preventDefault();
            
            // Remover clase activa de todas las pestañas
            document.querySelectorAll(".nav-tabs a").forEach(function(t) {
                t.classList.remove("active");
            });
            
            // Ocultar todos los contenidos
            document.querySelectorAll(".tab-content").forEach(function(c) {
                c.classList.remove("active");
            });
            
            // Activar la pestaña seleccionada
            this.classList.add("active");
            
            // Mostrar el contenido correspondiente
            const tabId = this.getAttribute("href");
            document.querySelector(tabId).classList.add("active");
        });
    });
});
</script>';

echo '</body></html>';
