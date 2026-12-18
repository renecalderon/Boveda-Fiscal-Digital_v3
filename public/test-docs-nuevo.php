<?php
// Script para depurar solicitudes al endpoint de documentos por categoría

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../bootstrap/app.php';

use App\Models\CategoriaProveedor;
use App\Models\CategoriaDocumentoRequisito;
use App\Models\TipoDocumento;
use App\Models\Proveedor;

// Iniciar la aplicación para poder usar los modelos
$app = app();
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Debug Endpoint</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
</head>
<body>
    <div class="container mt-4">
        <h1>Depuración del Endpoint de Documentos</h1>
        
        <?php
        // Obtener los parámetros de la solicitud
        $categoriaId = $_GET['categoria_id'] ?? null;
        $proveedorId = $_GET['proveedor_id'] ?? null;
        
        echo "<div class='alert alert-info'>";
        echo "<h4>Parámetros recibidos:</h4>";
        echo "Categoría ID: " . ($categoriaId ?? 'No especificado') . "<br>";
        echo "Proveedor ID: " . ($proveedorId ?? 'No especificado') . "<br>";
        echo "</div>";
        
        if (!$categoriaId) {
            echo "<div class='alert alert-danger'>Error: No se proporcionó ID de categoría</div>";
        } else {
            try {
                // 1. Buscar la categoría
                $categoria = CategoriaProveedor::find($categoriaId);
                
                if (!$categoria) {
                    echo "<div class='alert alert-danger'>Error: No se encontró la categoría con ID $categoriaId</div>";
                } else {
                    echo "<div class='alert alert-success'>";
                    echo "<h4>Categoría encontrada:</h4>";
                    echo "ID: {$categoria->id}<br>";
                    echo "Nombre: {$categoria->nombre}<br>";
                    echo "</div>";
                    
                    // 2. Obtener tipo de persona del proveedor si existe
                    $tipoPersona = 'ambos';
                    
                    if ($proveedorId) {
                        $proveedor = Proveedor::find($proveedorId);
                        if ($proveedor) {
                            $tipoPersona = $proveedor->getTipoPersonaPorRfc($proveedor->rfc);
                            echo "<div class='alert alert-success'>";
                            echo "<h4>Proveedor encontrado:</h4>";
                            echo "ID: {$proveedor->id}<br>";
                            echo "RFC: {$proveedor->rfc}<br>";
                            echo "Tipo de persona: {$tipoPersona}<br>";
                            echo "</div>";
                        } else {
                            echo "<div class='alert alert-warning'>Advertencia: No se encontró el proveedor con ID $proveedorId</div>";
                        }
                    } else {
                        echo "<div class='alert alert-warning'>Advertencia: No se proporcionó ID de proveedor, usando tipo de persona: $tipoPersona</div>";
                    }
                    
                    // 3. Verificar si la tabla tiene la columna aplica_a
                    $hasAplicaA = \Schema::hasColumn('categoria_documento_requisitos', 'aplica_a');
                    echo "<div class='alert " . ($hasAplicaA ? 'alert-success' : 'alert-warning') . "'>";
                    echo "La tabla categoria_documento_requisitos " . ($hasAplicaA ? 'SÍ' : 'NO') . " tiene la columna aplica_a";
                    echo "</div>";
                    
                    // 4. Consultar documentos requeridos
                    $query = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId);
                    
                    // Si existe la columna aplica_a, aplicamos el filtro
                    if ($hasAplicaA) {
                        $query->where(function($query) use ($tipoPersona) {
                            $query->where('aplica_a', $tipoPersona)
                                  ->orWhere('aplica_a', 'ambos')
                                  ->orWhereNull('aplica_a');
                        });
                    }
                    
                    // Agregar relación con documento
                    $query->with('documento');
                    
                    // Consulta SQL generada
                    $sql = $query->toSql();
                    $bindings = $query->getBindings();
                    
                    echo "<div class='alert alert-info'>";
                    echo "<h4>Consulta SQL:</h4>";
                    echo "<code>$sql</code>";
                    echo "<h5>Parámetros:</h5>";
                    echo "<pre>" . print_r($bindings, true) . "</pre>";
                    echo "</div>";
                    
                    // Ejecutar la consulta
                    $documentosRequisitos = $query->get();
                    
                    echo "<div class='alert " . ($documentosRequisitos->count() > 0 ? 'alert-success' : 'alert-warning') . "'>";
                    echo "<h4>Documentos encontrados: " . $documentosRequisitos->count() . "</h4>";
                    echo "</div>";
                    
                    // 5. Mostrar documentos encontrados
                    if ($documentosRequisitos->count() > 0) {
                        echo "<h3>Documentos requeridos para esta categoría:</h3>";
                        echo "<table class='table table-striped'>";
                        echo "<thead><tr><th>ID</th><th>Documento ID</th><th>Nombre del documento</th><th>Obligatorio</th><th>Aplica a</th></tr></thead>";
                        echo "<tbody>";
                        
                        foreach ($documentosRequisitos as $requisito) {
                            echo "<tr>";
                            echo "<td>{$requisito->id}</td>";
                            echo "<td>{$requisito->documento_id}</td>";
                            echo "<td>" . ($requisito->documento ? $requisito->documento->nombre : '<span class="text-danger">Documento no encontrado</span>') . "</td>";
                            echo "<td>" . ($requisito->es_obligatorio ? 'Sí' : 'No') . "</td>";
                            echo "<td>" . ($requisito->aplica_a ?? 'Ambos') . "</td>";
                            echo "</tr>";
                        }
                        
                        echo "</tbody></table>";
                        
                        // 6. Intentar renderizar la vista
                        echo "<h3>Vista renderizada:</h3>";
                        echo "<div class='border p-3'>";
                        try {
                            $documentosExistentes = [];
                            if ($proveedorId) {
                                $documentosExistentes = \App\Models\DocumentoProveedor::where('proveedor_id', $proveedorId)->get()
                                    ->keyBy('documento_id');
                            }
                            
                            $view = view('proveedores.partials.documentos', [
                                'categoria' => $categoria,
                                'documentosRequisitos' => $documentosRequisitos,
                                'documentosExistentes' => $documentosExistentes,
                                'proveedorId' => $proveedorId
                            ])->render();
                            
                            echo $view;
                        } catch (\Exception $e) {
                            echo "<div class='alert alert-danger'>";
                            echo "<h4>Error al renderizar la vista:</h4>";
                            echo "<p>{$e->getMessage()}</p>";
                            echo "<pre>{$e->getTraceAsString()}</pre>";
                            echo "</div>";
                        }
                        echo "</div>";
                    } else {
                        // Si no hay documentos, verificar si hay algún dato en la tabla
                        $totalRequisitos = CategoriaDocumentoRequisito::count();
                        $totalCategorias = CategoriaProveedor::count();
                        $totalDocumentos = TipoDocumento::count();
                        
                        echo "<div class='alert alert-warning'>";
                        echo "<h4>No hay documentos configurados para esta categoría</h4>";
                        echo "<p>Estadísticas del sistema:</p>";
                        echo "<ul>";
                        echo "<li>Total de requisitos en la tabla: $totalRequisitos</li>";
                        echo "<li>Total de categorías en el sistema: $totalCategorias</li>";
                        echo "<li>Total de tipos de documentos: $totalDocumentos</li>";
                        echo "</ul>";
                        
                        // Verificar si hay registros sin filtro
                        $sinFiltros = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId)->count();
                        echo "<p>Total de requisitos para esta categoría (sin filtros): $sinFiltros</p>";
                        
                        if ($sinFiltros > 0) {
                            echo "<p class='text-danger'>¡Atención! Hay requisitos para esta categoría, pero fueron filtrados por el tipo de persona.</p>";
                        } else {
                            echo "<p>No hay requisitos configurados para esta categoría. Se debe configurar en la administración.</p>";
                        }
                        
                        echo "</div>";
                    }
                }
            } catch (\Exception $e) {
                echo "<div class='alert alert-danger'>";
                echo "<h4>Error:</h4>";
                echo "<p>{$e->getMessage()}</p>";
                echo "<pre>{$e->getTraceAsString()}</pre>";
                echo "</div>";
            }
        }
        ?>
        
        <h3 class="mt-4">Formulario de prueba</h3>
        <form method="GET" class="mb-4">
            <div class="form-group">
                <label for="categoria_id">Categoría ID:</label>
                <select name="categoria_id" id="categoria_id" class="form-control">
                    <option value="">Seleccione una categoría</option>
                    <?php
                    $categorias = CategoriaProveedor::all();
                    foreach ($categorias as $cat) {
                        $selected = ($categoriaId == $cat->id) ? 'selected' : '';
                        echo "<option value='{$cat->id}' $selected>{$cat->nombre} (ID: {$cat->id})</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="proveedor_id">Proveedor ID:</label>
                <input type="text" name="proveedor_id" id="proveedor_id" class="form-control" value="<?php echo htmlspecialchars($proveedorId ?? ''); ?>">
            </div>
            <button type="submit" class="btn btn-primary">Probar</button>
        </form>
    </div>
</body>
</html>
