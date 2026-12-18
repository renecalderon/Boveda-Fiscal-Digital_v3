<?php
/**
 * Script de diagnóstico directo para el problema de documentos por categoría
 * 
 * Este script puede ejecutarse directamente en el navegador y muestra 
 * información de diagnóstico sin necesidad de escribir en logs
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CategoriaProveedor;
use App\Models\TipoDocumento;
use App\Models\CategoriaDocumentoRequisito;

// Valores por defecto y parámetros
$categoriaId = $_GET['categoria_id'] ?? null;
$proveedorId = $_GET['proveedor_id'] ?? null;
$tipoPersona = $_GET['tipo_persona'] ?? 'ambos';
$formato = $_GET['formato'] ?? 'html';

// Función para mostrar cabecera HTML
function mostrarCabecera($titulo) {
    return '<!DOCTYPE html>
    <html>
    <head>
        <title>' . $titulo . '</title>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
        <style>
            body { padding: 20px; }
            pre { background-color: #f8f9fa; padding: 15px; border-radius: 5px; max-height: 300px; overflow-y: auto; }
            .success { color: green; }
            .warning { color: orange; }
            .error { color: red; }
        </style>
    </head>
    <body>
        <div class="container-fluid">
            <h1>' . $titulo . '</h1>';
}

// Función para mostrar pie HTML
function mostrarPie() {
    return '
            <hr>
            <footer class="mt-4 text-muted">
                <p>Diagnóstico generado: ' . date('Y-m-d H:i:s') . '</p>
            </footer>
        </div>
        <script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>';
}

// Si es JSON, configurar cabeceras
if ($formato === 'json') {
    header('Content-Type: application/json');
    $resultado = [
        'timestamp' => date('Y-m-d H:i:s'),
        'parametros' => [
            'categoria_id' => $categoriaId,
            'proveedor_id' => $proveedorId,
            'tipo_persona' => $tipoPersona
        ],
        'resultados' => []
    ];
} else {
    // Mostrar formulario HTML si no hay categoría seleccionada
    if (!$categoriaId) {
        echo mostrarCabecera('Diagnóstico de Documentos por Categoría');
        
        // Formulario para seleccionar parámetros
        echo '<div class="card mb-4">
            <div class="card-header bg-primary text-white">
                Parámetros de diagnóstico
            </div>
            <div class="card-body">
                <form method="get">
                    <div class="form-group">
                        <label for="categoria_id">Categoría:</label>
                        <select name="categoria_id" id="categoria_id" class="form-control" required>';
                        
                        // Listar categorías disponibles
                        $categorias = CategoriaProveedor::all();
                        foreach ($categorias as $categoria) {
                            echo '<option value="' . $categoria->id . '">' . $categoria->nombre . ' (ID: ' . $categoria->id . ')</option>';
                        }
                        
                        echo '</select>
                    </div>
                    
                    <div class="form-group">
                        <label for="proveedor_id">ID del Proveedor (opcional):</label>
                        <input type="number" name="proveedor_id" id="proveedor_id" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label for="tipo_persona">Tipo de persona:</label>
                        <select name="tipo_persona" id="tipo_persona" class="form-control">
                            <option value="ambos">Ambos</option>
                            <option value="fisica">Persona Física</option>
                            <option value="moral">Persona Moral</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="formato">Formato de salida:</label>
                        <select name="formato" id="formato" class="form-control">
                            <option value="html">HTML</option>
                            <option value="json">JSON</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">Ejecutar diagnóstico</button>
                </form>
            </div>
        </div>';
        
        // Mostrar información sobre las tablas
        echo '<div class="card mb-4">
            <div class="card-header bg-info text-white">
                Información de la base de datos
            </div>
            <div class="card-body">
                <p>Categorías disponibles: ' . CategoriaProveedor::count() . '</p>
                <p>Tipos de documentos: ' . TipoDocumento::count() . '</p>
                <p>Requisitos configurados: ' . CategoriaDocumentoRequisito::count() . '</p>
            </div>
        </div>';
        
        echo mostrarPie();
        exit;
    }
    
    // Mostrar cabecera HTML
    echo mostrarCabecera('Resultados del diagnóstico');
    
    // Mostrar parámetros utilizados
    echo '<div class="alert alert-info">
        <strong>Parámetros:</strong><br>
        Categoría ID: ' . $categoriaId . '<br>
        Proveedor ID: ' . ($proveedorId ?? 'No especificado') . '<br>
        Tipo de persona: ' . $tipoPersona . '
    </div>';
}

// Iniciar diagnóstico
$logs = [];
$logs[] = "Iniciando diagnóstico para categoría ID: " . $categoriaId;

try {
    // 1. Verificar si la categoría existe
    $categoria = CategoriaProveedor::find($categoriaId);
    
    if ($categoria) {
        $logs[] = "✅ Categoría encontrada: " . $categoria->nombre . " (ID: " . $categoria->id . ")";
        
        if ($formato === 'json') {
            $resultado['categoria'] = $categoria->toArray();
        } else {
            echo '<div class="alert alert-success">
                <strong>Categoría encontrada:</strong> ' . $categoria->nombre . ' (ID: ' . $categoria->id . ')
            </div>';
        }
    } else {
        $logs[] = "❌ Categoría no encontrada con ID: " . $categoriaId;
        
        if ($formato === 'json') {
            $resultado['error'] = "Categoría no encontrada";
            $resultado['resultados'][] = [
                'tipo' => 'error',
                'mensaje' => "Categoría con ID $categoriaId no existe en la base de datos"
            ];
            echo json_encode($resultado, JSON_PRETTY_PRINT);
            exit;
        } else {
            echo '<div class="alert alert-danger">
                <strong>Error:</strong> La categoría con ID ' . $categoriaId . ' no existe en la base de datos.
            </div>';
            echo mostrarPie();
            exit;
        }
    }
    
    // 2. Verificar documentos requisitos para esta categoría
    $logs[] = "Consultando requisitos para categoría ID: " . $categoriaId;
    
    // Crear la consulta base
    $query = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId);
    
    // Filtrar por tipo de persona si es necesario
    if ($tipoPersona != 'ambos') {
        $logs[] = "Aplicando filtro para tipo de persona: " . $tipoPersona;
        
        $query->where(function($q) use ($tipoPersona) {
            $q->where('aplica_a', $tipoPersona)
              ->orWhere('aplica_a', 'ambos')
              ->orWhereNull('aplica_a');
        });
    }
    
    // Obtener SQL
    $sql = $query->toSql();
    $bindings = $query->getBindings();
    $logs[] = "SQL: " . $sql;
    $logs[] = "Bindings: " . json_encode($bindings);
    
    // Ejecutar la consulta
    $documentosRequisitos = $query->get();
    $logs[] = "Total de requisitos encontrados: " . $documentosRequisitos->count();
    
    if ($documentosRequisitos->isEmpty()) {
        $logs[] = "⚠️ No se encontraron requisitos para esta categoría";
        
        if ($formato === 'json') {
            $resultado['requisitos'] = [];
            $resultado['total_requisitos'] = 0;
            $resultado['resultados'][] = [
                'tipo' => 'advertencia',
                'mensaje' => "No se encontraron requisitos para la categoría $categoriaId"
            ];
        } else {
            echo '<div class="alert alert-warning">
                <strong>Advertencia:</strong> No se encontraron requisitos para esta categoría.
            </div>';
            
            // Mostrar una sección con posibles soluciones
            echo '<div class="card mb-4">
                <div class="card-header bg-info text-white">
                    Soluciones posibles
                </div>
                <div class="card-body">
                    <p>Si deberían existir requisitos para esta categoría, verifique:</p>
                    <ol>
                        <li>Que existan registros en la tabla <code>categoria_documento_requisitos</code> para esta categoría.</li>
                        <li>Que el campo <code>aplica_a</code> de los requisitos sea compatible con el tipo de persona seleccionado.</li>
                    </ol>
                </div>
            </div>';
        }
    } else {
        $logs[] = "✅ Se encontraron " . $documentosRequisitos->count() . " requisitos";
        
        // 3. Verificar la relación con documentos
        $logs[] = "Verificando relación con documentos...";
        
        // Cargar relación con documento
        $documentosRequisitos->load('documento');
        
        // Contar documentos con relación
        $conDocumento = 0;
        $sinDocumento = 0;
        $documentosRelacionados = [];
        
        foreach ($documentosRequisitos as $req) {
            if (isset($req->documento)) {
                $conDocumento++;
                $documentosRelacionados[] = [
                    'id' => $req->id,
                    'documento_id' => $req->documento_id,
                    'nombre' => $req->documento->nombre,
                    'es_obligatorio' => $req->es_obligatorio,
                    'aplica_a' => $req->aplica_a
                ];
            } else {
                $sinDocumento++;
            }
        }
        
        $logs[] = "Requisitos con documento relacionado: " . $conDocumento;
        $logs[] = "Requisitos sin documento relacionado: " . $sinDocumento;
        
        if ($formato === 'json') {
            $resultado['requisitos'] = $documentosRequisitos->toArray();
            $resultado['total_requisitos'] = $documentosRequisitos->count();
            $resultado['con_documento'] = $conDocumento;
            $resultado['sin_documento'] = $sinDocumento;
            $resultado['documentos_relacionados'] = $documentosRelacionados;
        } else {
            if ($sinDocumento > 0) {
                echo '<div class="alert alert-warning">
                    <strong>Advertencia:</strong> ' . $sinDocumento . ' requisitos no tienen documento relacionado.
                </div>';
            } else {
                echo '<div class="alert alert-success">
                    <strong>Todos los requisitos tienen documento relacionado.</strong>
                </div>';
            }
            
            // Mostrar tabla de requisitos encontrados
            echo '<div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    Requisitos encontrados (' . $documentosRequisitos->count() . ')
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>ID Documento</th>
                                    <th>Nombre Documento</th>
                                    <th>Aplica a</th>
                                    <th>Obligatorio</th>
                                </tr>
                            </thead>
                            <tbody>';
                            
                            foreach ($documentosRequisitos as $req) {
                                $tieneRelacion = isset($req->documento);
                                $nombreDocumento = $tieneRelacion ? $req->documento->nombre : '<span class="text-danger">No disponible</span>';
                                $claseEstado = $tieneRelacion ? '' : 'table-danger';
                                
                                echo '<tr class="' . $claseEstado . '">
                                    <td>' . $req->id . '</td>
                                    <td>' . $req->documento_id . '</td>
                                    <td>' . $nombreDocumento . '</td>
                                    <td>' . ($req->aplica_a ?? 'ambos') . '</td>
                                    <td>' . ($req->es_obligatorio ? 'Sí' : 'No') . '</td>
                                </tr>';
                            }
                            
                            echo '</tbody>
                        </table>
                    </div>
                </div>
            </div>';
        }
        
        // 4. Intentar cargar los documentos manualmente
        if ($sinDocumento > 0) {
            $logs[] = "Intentando cargar documentos manualmente...";
            
            try {
                $documentoIds = $documentosRequisitos->pluck('documento_id')->toArray();
                $documentos = TipoDocumento::whereIn('id', $documentoIds)->get();
                
                $logs[] = "Documentos encontrados manualmente: " . $documentos->count();
                
                $documentosPorId = [];
                foreach ($documentos as $doc) {
                    $documentosPorId[$doc->id] = $doc;
                }
                
                $resultadoVerificacion = [];
                foreach ($documentosRequisitos as $req) {
                    if (!isset($req->documento) && isset($documentosPorId[$req->documento_id])) {
                        $resultadoVerificacion[] = [
                            'req_id' => $req->id,
                            'documento_id' => $req->documento_id,
                            'documento_nombre' => $documentosPorId[$req->documento_id]->nombre,
                            'mensaje' => 'Documento encontrado manualmente'
                        ];
                    } elseif (!isset($req->documento)) {
                        $resultadoVerificacion[] = [
                            'req_id' => $req->id,
                            'documento_id' => $req->documento_id,
                            'mensaje' => 'Documento no encontrado en la base de datos'
                        ];
                    }
                }
                
                if ($formato === 'json') {
                    $resultado['documentos_verificacion'] = $resultadoVerificacion;
                } else if (!empty($resultadoVerificacion)) {
                    echo '<div class="card mb-4">
                        <div class="card-header bg-info text-white">
                            Verificación manual de documentos
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-bordered">
                                    <thead>
                                        <tr>
                                            <th>ID Requisito</th>
                                            <th>ID Documento</th>
                                            <th>Resultado</th>
                                        </tr>
                                    </thead>
                                    <tbody>';
                                    
                                    foreach ($resultadoVerificacion as $item) {
                                        $clase = isset($item['documento_nombre']) ? 'table-success' : 'table-danger';
                                        $mensaje = isset($item['documento_nombre']) 
                                            ? 'Documento encontrado: ' . $item['documento_nombre']
                                            : 'Documento no encontrado en la base de datos';
                                        
                                        echo '<tr class="' . $clase . '">
                                            <td>' . $item['req_id'] . '</td>
                                            <td>' . $item['documento_id'] . '</td>
                                            <td>' . $mensaje . '</td>
                                        </tr>';
                                    }
                                    
                                    echo '</tbody>
                                </table>
                            </div>
                        </div>
                    </div>';
                }
            } catch (\Exception $e) {
                $logs[] = "Error al verificar documentos manualmente: " . $e->getMessage();
                
                if ($formato === 'json') {
                    $resultado['resultados'][] = [
                        'tipo' => 'error',
                        'mensaje' => "Error al verificar documentos manualmente: " . $e->getMessage()
                    ];
                }
            }
        }
    }
    
} catch (\Exception $e) {
    $logs[] = "❌ Error en el diagnóstico: " . $e->getMessage();
    $logs[] = "Stack trace: " . $e->getTraceAsString();
    
    if ($formato === 'json') {
        $resultado['error'] = $e->getMessage();
        $resultado['stack_trace'] = $e->getTraceAsString();
    } else {
        echo '<div class="alert alert-danger">
            <strong>Error:</strong> ' . $e->getMessage() . '
            <p><small>Archivo: ' . $e->getFile() . ' (línea ' . $e->getLine() . ')</small></p>
        </div>';
    }
}

// Mostrar los logs
if ($formato === 'json') {
    $resultado['logs'] = $logs;
    echo json_encode($resultado, JSON_PRETTY_PRINT);
} else {
    echo '<div class="card">
        <div class="card-header bg-secondary text-white">
            Log del diagnóstico
        </div>
        <div class="card-body">
            <pre>' . implode("\n", $logs) . '</pre>
        </div>
    </div>';
    
    echo '<div class="mt-4">
        <a href="' . $_SERVER['PHP_SELF'] . '" class="btn btn-primary">Realizar otro diagnóstico</a>
        <a href="test-verificar-relaciones.php" class="btn btn-info ml-2">Verificar relaciones en detalle</a>
        <a href="test-diagnostico-completo.php" class="btn btn-secondary ml-2">Diagnóstico completo</a>
    </div>';
    
    echo mostrarPie();
}
