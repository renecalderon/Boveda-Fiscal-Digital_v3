<?php
/**
 * Script para verificar la relación entre documentos y categorías
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CategoriaProveedor;
use App\Models\CategoriaDocumentoRequisito;
use App\Models\TipoDocumento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Función para depurar y mostrar información detallada
function debug($label, $data) {
    echo "<div style='margin-bottom: 20px;'>";
    echo "<h3>{$label}</h3>";
    
    if (is_string($data)) {
        echo "<pre>{$data}</pre>";
    } elseif (is_array($data) || is_object($data)) {
        echo "<pre>" . print_r($data, true) . "</pre>";
    } elseif (is_null($data)) {
        echo "<p><em>NULL</em></p>";
    } elseif (is_bool($data)) {
        echo "<p><em>" . ($data ? 'TRUE' : 'FALSE') . "</em></p>";
    } else {
        echo "<p>{$data}</p>";
    }
    
    echo "</div>";
}

echo "<!DOCTYPE html>
<html>
<head>
    <title>Verificación de Documentos por Categoría</title>
    <meta charset=\"utf-8\">
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; line-height: 1.6; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 15px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        h1 { color: #333; border-bottom: 1px solid #ccc; padding-bottom: 10px; }
        h2 { color: #444; margin-top: 30px; border-bottom: 1px dashed #ddd; }
        h3 { color: #555; }
        .error { color: red; }
        .success { color: green; }
        .warning { color: orange; }
        pre { background: #f5f5f5; padding: 10px; border-radius: 4px; overflow-x: auto; }
        .form { background: #f8f8f8; padding: 15px; border: 1px solid #ddd; margin-bottom: 20px; }
        .form label { display: block; margin-bottom: 5px; }
        .form input, .form select { margin-bottom: 15px; padding: 5px; }
        .form button { padding: 8px 15px; background: #4CAF50; color: white; border: none; cursor: pointer; }
        .add-new { margin-top: 20px; padding: 10px; background: #e0f7fa; border: 1px solid #80deea; }
    </style>
</head>
<body>";

echo "<h1>Verificación de Documentos por Categoría</h1>";

// Verificar estructura de tablas
echo "<h2>Estructura de Tablas</h2>";

try {
    $tables = [
        'categorias_proveedor' => CategoriaProveedor::getTable(),
        'tipos_documentos' => TipoDocumento::getTable(),
        'categoria_documento_requisitos' => CategoriaDocumentoRequisito::getTable()
    ];

    foreach ($tables as $expectedName => $actualName) {
        echo "<h3>Tabla: {$actualName} " . ($expectedName != $actualName ? "(Esperada: {$expectedName})" : "") . "</h3>";
        if (Schema::hasTable($actualName)) {
            $columns = Schema::getColumnListing($actualName);
            echo "<table>";
            echo "<tr><th>Columna</th><th>Tipo</th></tr>";
            
            foreach ($columns as $column) {
                $columnType = DB::getSchemaBuilder()->getColumnType($actualName, $column);
                echo "<tr><td>{$column}</td><td>{$columnType}</td></tr>";
            }
            
            echo "</table>";
        } else {
            echo "<p class='error'>La tabla {$actualName} no existe en la base de datos</p>";
        }
    }
} catch (\Exception $e) {
    echo "<p class='error'>Error al verificar estructura de tablas: " . $e->getMessage() . "</p>";
}

// Verificar si existe la categoría seleccionada o usar la primera
$categoriaId = isset($_GET['categoria']) ? (int)$_GET['categoria'] : 1;

echo "<form method=\"get\">
    <label>Seleccione una categoría:</label>
    <select name=\"categoria\" onchange=\"this.form.submit()\">";

// Listar todas las categorías
$categorias = CategoriaProveedor::all();
foreach ($categorias as $categoria) {
    $selected = $categoria->id == $categoriaId ? 'selected' : '';
    echo "<option value=\"{$categoria->id}\" {$selected}>{$categoria->nombre}</option>";
}

echo "</select>
</form>";

// Obtener la categoría seleccionada
$categoria = CategoriaProveedor::find($categoriaId);

if (!$categoria) {
    echo "<p class=\"error\">La categoría seleccionada no existe</p>";
} else {
    echo "<h2>Categoría: {$categoria->nombre} (ID: {$categoria->id})</h2>";
    
    // Obtener los requisitos para esta categoría
    $requisitos = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId)->get();
    
    if ($requisitos->isEmpty()) {
        echo "<p class=\"error\">No hay requisitos de documentos configurados para esta categoría.</p>";
        echo "<p>Para solucionar esto, necesita agregar registros a la tabla <code>categoria_documento_requisitos</code> con esta categoría.</p>";
        
        // Mostrar formulario para agregar un requisito
        $documentos = TipoDocumento::all();
        
        if ($documentos->isEmpty()) {
            echo "<p class=\"error\">No hay tipos de documentos disponibles. Primero debe agregar documentos a la tabla <code>tipos_documentos</code>.</p>";
        } else {
            echo "<h3>Agregar un requisito para esta categoría:</h3>";
            echo "<form method=\"post\" action=\"crear-requisito.php\">";
            echo "<input type=\"hidden\" name=\"categoria_id\" value=\"{$categoriaId}\">";
            
            echo "<table>";
            echo "<tr><th>Documento</th><th>Obligatorio</th><th>Aplica a</th></tr>";
            echo "<tr>";
            
            echo "<td><select name=\"documento_id\">";
            foreach ($documentos as $documento) {
                echo "<option value=\"{$documento->id}\">{$documento->nombre}</option>";
            }
            echo "</select></td>";
            
            echo "<td><select name=\"es_obligatorio\">
                <option value=\"1\">Sí</option>
                <option value=\"0\">No</option>
            </select></td>";
            
            echo "<td><select name=\"aplica_a\">
                <option value=\"ambos\">Ambos</option>
                <option value=\"persona_natural\">Persona Natural</option>
                <option value=\"persona_juridica\">Persona Jurídica</option>
            </select></td>";
            
            echo "</tr>";
            echo "</table>";
            
            echo "<button type=\"submit\">Agregar Requisito</button>";
            echo "</form>";
        }
    } else {
        echo "<p class=\"success\">Se encontraron {$requisitos->count()} requisitos para esta categoría.</p>";
        
        echo "<h3>Requisitos configurados:</h3>";
        echo "<table>";
        echo "<tr><th>ID</th><th>Documento ID</th><th>Nombre del Documento</th><th>Obligatorio</th><th>Aplica a</th></tr>";
        
        $hayErrores = false;
        
        foreach ($requisitos as $requisito) {
            $documento = null;
            $error = null;
            
            try {
                // Intentar cargar la relación documento
                $documento = $requisito->documento;
                if (!$documento) {
                    $error = "El documento ID {$requisito->documento_id} no existe en la tabla tipos_documentos";
                    $hayErrores = true;
                }
            } catch (\Exception $e) {
                $error = "Error al cargar el documento: " . $e->getMessage();
                $hayErrores = true;
            }
            
            echo "<tr>";
            echo "<td>{$requisito->id}</td>";
            echo "<td>{$requisito->documento_id}</td>";
            echo "<td>" . ($error ? "<span class=\"error\">{$error}</span>" : $documento->nombre) . "</td>";
            echo "<td>" . ($requisito->es_obligatorio ? 'Sí' : 'No') . "</td>";
            echo "<td>{$requisito->aplica_a}</td>";
            echo "</tr>";
        }
        
        echo "</table>";
        
        if ($hayErrores) {
            echo "<p class=\"error\">Se encontraron errores en algunos requisitos. Revise la tabla anterior.</p>";
        } else {
            echo "<p class=\"success\">Todos los requisitos están correctamente configurados.</p>";
        }
    }
}

// Verificar la estructura de la tabla tipos_documentos
echo "<h2>Verificación de la tabla tipos_documentos</h2>";

try {
    $documentosCount = DB::table('tipos_documentos')->count();
    echo "<p>La tabla tiene {$documentosCount} registros.</p>";
    
    if ($documentosCount > 0) {
        echo "<table>";
        echo "<tr><th>ID</th><th>Nombre</th></tr>";
        
        $documentos = DB::table('tipos_documentos')->limit(10)->get();
        foreach ($documentos as $doc) {
            echo "<tr>";
            echo "<td>{$doc->id}</td>";
            echo "<td>{$doc->nombre}</td>";
            echo "</tr>";
        }
        
        echo "</table>";
    } else {
        echo "<p class=\"error\">No hay registros en la tabla tipos_documentos.</p>";
    }
} catch (\Exception $e) {
    echo "<p class=\"error\">Error al acceder a la tabla tipos_documentos: " . $e->getMessage() . "</p>";
}

// Mostrar diagnóstico y solución
echo "<h2>Diagnóstico y Solución</h2>";

echo "<h3>Resultado del análisis:</h3>";

echo "<ul>";
if (isset($hayErrores) && $hayErrores) {
    echo "<li class=\"error\">Hay requisitos que apuntan a documentos inexistentes.</li>";
} else if (isset($requisitos) && $requisitos->isEmpty()) {
    echo "<li class=\"error\">La categoría no tiene requisitos configurados.</li>";
} else {
    echo "<li class=\"success\">La estructura de datos parece estar correcta.</li>";
}

if ($documentosCount == 0) {
    echo "<li class=\"error\">No hay documentos en la tabla tipos_documentos.</li>";
}
echo "</ul>";

echo "<h3>Soluciones recomendadas:</h3>";

echo "<ol>";
if (isset($hayErrores) && $hayErrores) {
    echo "<li>Corrija los requisitos que apuntan a documentos inexistentes actualizando la columna documento_id.</li>";
} 

if (isset($requisitos) && $requisitos->isEmpty()) {
    echo "<li>Agregue requisitos para la categoría seleccionada usando el formulario de arriba.</li>";
}

if ($documentosCount == 0) {
    echo "<li>Agregue documentos a la tabla tipos_documentos.</li>";
}

echo "<li>Verifique que la función JavaScript cargarDocumentos() en la vista de edición llame correctamente al método getDocumentosPorCategoria.</li>";
echo "</ol>";

// Mostrar código del modelo TipoDocumento
echo "<h3>Verificación del modelo TipoDocumento:</h3>";

$modelContent = file_get_contents(__DIR__ . '/../app/Models/TipoDocumento.php');
echo "<pre>" . htmlspecialchars($modelContent) . "</pre>";

// Mostrar modelos y sus atributos
echo "<h2>Modelos y Atributos</h2>";

try {
    $models = [
        'CategoriaProveedor' => new CategoriaProveedor(),
        'TipoDocumento' => new TipoDocumento(),
        'CategoriaDocumentoRequisito' => new CategoriaDocumentoRequisito()
    ];
    
    foreach ($models as $name => $model) {
        echo "<h3>Modelo: {$name}</h3>";
        echo "<ul>";
        echo "<li><strong>Tabla:</strong> " . $model->getTable() . "</li>";
        echo "<li><strong>Clave primaria:</strong> " . $model->getKeyName() . "</li>";
        echo "<li><strong>Timestamps:</strong> " . ($model->timestamps ? 'Sí' : 'No') . "</li>";
        echo "</ul>";
        
        echo "<h4>Métodos de Relación</h4>";
        $methods = get_class_methods($model);
        $relationMethods = array_filter($methods, function($method) use ($model) {
            // Filtrar solo métodos potenciales de relación
            if (strpos($method, '__') === 0 || in_array($method, ['getTable', 'getKeyName', 'getKey', 'save'])) {
                return false;
            }
            
            try {
                // Intentar llamar al método para ver si es una relación
                $relation = $model->$method();
                return is_object($relation) && method_exists($relation, 'getRelated');
            } catch (\Exception $e) {
                return false;
            }
        });
        
        if ($relationMethods) {
            echo "<ul>";
            foreach ($relationMethods as $method) {
                echo "<li>{$method}()</li>";
            }
            echo "</ul>";
        } else {
            echo "<p>No se encontraron métodos de relación</p>";
        }
    }
} catch (\Exception $e) {
    echo "<p class='error'>Error al analizar modelos: " . $e->getMessage() . "</p>";
}

// Diagnóstico de la carga AJAX
echo "<h2>Diagnóstico de Carga AJAX</h2>";

try {
    // Extraer la consulta que se usaría para cargar documentos por categoría
    $categoriaId = $_GET['categoria'] ?? 1; // Usar ID 1 como ejemplo si no se especifica
    
    $controllerMethod = <<<'CODE'
    public function getDocumentosPorCategoria(Request $request)
    {
        $categoriaId = $request->input('categoria_id');
        $tipoPersona = $request->input('tipo_persona');
        
        if (!$categoriaId) {
            return response()->json(['error' => 'Categoría no especificada'], 400);
        }
        
        try {
            $categoria = CategoriaProveedor::findOrFail($categoriaId);
            $documentos = $categoria->documentosPorTipoPersona($tipoPersona);
            
            return response()->json($documentos);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
CODE;
    
    debug("Método del Controlador", $controllerMethod);
    
    echo "<h3>Simulación de Carga AJAX</h3>";
    
    foreach (['persona_natural', 'persona_juridica', 'ambos'] as $tipoPersona) {
        try {
            $categoria = CategoriaProveedor::find($categoriaId);
            if (!$categoria) {
                echo "<p class='error'>Categoría ID {$categoriaId} no encontrada</p>";
                continue;
            }
            
            if (method_exists($categoria, 'documentosPorTipoPersona')) {
                $documentos = $categoria->documentosPorTipoPersona($tipoPersona);
                
                echo "<h4>Tipo de Persona: {$tipoPersona}</h4>";
                if ($documentos->count()) {
                    echo "<table>";
                    echo "<tr><th>ID</th><th>Documento</th><th>Obligatorio</th></tr>";
                    
                    foreach ($documentos as $doc) {
                        echo "<tr>";
                        echo "<td>{$doc->id}</td>";
                        echo "<td>{$doc->nombre}</td>";
                        echo "<td>" . ($doc->pivot->es_obligatorio ? 'Sí' : 'No') . "</td>";
                        echo "</tr>";
                    }
                    echo "</table>";
                } else {
                    echo "<p class='warning'>No se encontraron documentos para este tipo de persona</p>";
                }
            } else {
                echo "<p class='error'>El método documentosPorTipoPersona no existe en el modelo CategoriaProveedor</p>";
            }
        } catch (\Exception $e) {
            echo "<p class='error'>Error al simular carga AJAX para {$tipoPersona}: " . $e->getMessage() . "</p>";
        }
    }
    
    // Mostrar código JavaScript de ejemplo
    $ajaxCode = <<<'CODE'
    function cargarDocumentosPorCategoria(categoriaId, tipoPersona) {
        if (!categoriaId) return;
        
        $.ajax({
            url: '/api/documentos-por-categoria',
            method: 'GET',
            data: {
                categoria_id: categoriaId,
                tipo_persona: tipoPersona
            },
            success: function(response) {
                console.log('Documentos cargados:', response);
                // Actualizar la interfaz con los documentos
                if (response && response.length) {
                    // Código para mostrar documentos
                } else {
                    console.warn('No se encontraron documentos para esta categoría');
                }
            },
            error: function(xhr) {
                console.error('Error al cargar documentos:', xhr.responseText);
            }
        });
    }
    
    // Ejemplo de uso
    $('#categoria_id').change(function() {
        var categoriaId = $(this).val();
        var tipoPersona = $('#tipo_persona').val();
        cargarDocumentosPorCategoria(categoriaId, tipoPersona);
    });
CODE;
    
    debug("Código JavaScript para AJAX", $ajaxCode);
} catch (\Exception $e) {
    echo "<p class='error'>Error en diagnóstico AJAX: " . $e->getMessage() . "</p>";
}

echo "</body></html>";
