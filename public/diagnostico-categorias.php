<?php
/**
 * Script de diagnóstico para depurar problemas con la actualización de categorías de proveedores
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\Proveedor;
use App\Models\CategoriaProveedor;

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
            table th, table td { font-size: 0.9rem; }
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
        <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            $(function() {
                // Inicializar tooltips
                $("[data-toggle=\'tooltip\']").tooltip();
                
                // Implementar prueba de actualización
                $("#btn-test-update").click(function() {
                    var proveedorId = $("#test-proveedor-id").val();
                    var categoriaId = $("#test-categoria-id").val();
                    
                    if (!proveedorId || !categoriaId) {
                        alert("Selecciona un proveedor y una categoría para probar");
                        return;
                    }
                    
                    $("#test-result").html("<div class=\'alert alert-info\'>Enviando solicitud...</div>");
                    
                    // Crear FormData
                    var formData = new FormData();
                    formData.append("_token", $("meta[name=\'csrf-token\']").attr("content"));
                    formData.append("categoria_proveedor_id", categoriaId);
                    
                    // Realizar petición AJAX
                    $.ajax({
                        url: "/proveedores/" + proveedorId + "/update-categoria",
                        type: "POST",
                        headers: {
                            "X-CSRF-TOKEN": $("meta[name=\'csrf-token\']").attr("content"),
                            "Accept": "application/json"
                        },
                        data: formData,
                        contentType: false,
                        processData: false,
                        cache: false,
                        dataType: "json",
                        success: function(response) {
                            $("#test-result").html(
                                "<div class=\'alert alert-success\'>" +
                                "<h5><i class=\'fas fa-check-circle\'></i> Éxito</h5>" +
                                "<p>Categoría actualizada correctamente</p>" +
                                "<pre>" + JSON.stringify(response, null, 2) + "</pre>" +
                                "</div>"
                            );
                            
                            // Recargar la tabla de proveedores
                            setTimeout(function() {
                                window.location.reload();
                            }, 2000);
                        },
                        error: function(xhr, status, error) {
                            var errorDetails = "";
                            try {
                                var response = JSON.parse(xhr.responseText);
                                errorDetails = response.message || "";
                            } catch(e) {
                                errorDetails = xhr.responseText || "";
                            }
                            
                            $("#test-result").html(
                                "<div class=\'alert alert-danger\'>" +
                                "<h5><i class=\'fas fa-exclamation-triangle\'></i> Error</h5>" +
                                "<p><strong>Estado:</strong> " + status + "</p>" +
                                "<p><strong>Error:</strong> " + error + "</p>" +
                                "<p><strong>Detalles:</strong></p>" +
                                "<pre>" + errorDetails + "</pre>" +
                                "</div>"
                            );
                        }
                    });
                });
            });
        </script>
    </body>
    </html>';
}

// Iniciar salida
echo mostrarCabecera('Diagnóstico de Categorías de Proveedores');

// 1. Verificar estructura de la tabla proveedores
echo '<div class="card mb-4">
    <div class="card-header">
        <h3>1. Estructura de la tabla proveedores</h3>
    </div>
    <div class="card-body">';

if (Schema::hasTable('proveedores')) {
    echo '<div class="alert alert-success">La tabla proveedores existe</div>';
    
    // Obtener columnas
    $columnas = Schema::getColumnListing('proveedores');
    
    // Verificar si existe la columna categoria_proveedor_id
    if (in_array('categoria_proveedor_id', $columnas)) {
        echo '<div class="alert alert-success">La columna categoria_proveedor_id existe en la tabla</div>';
    } else {
        echo '<div class="alert alert-danger">La columna categoria_proveedor_id NO existe en la tabla</div>';
    }
    
    echo '<h5 class="mt-3">Columnas en la tabla:</h5>';
    echo '<table class="table table-sm table-striped">
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Tipo</th>
                <th>Nullable</th>
            </tr>
        </thead>
        <tbody>';
    
    // Obtener información detallada de cada columna
    $columnInfo = DB::select("SHOW COLUMNS FROM proveedores");
    foreach ($columnInfo as $col) {
        echo '<tr>
            <td>' . $col->Field . '</td>
            <td>' . $col->Type . '</td>
            <td>' . ($col->Null === 'YES' ? 'Sí' : 'No') . '</td>
        </tr>';
    }
    
    echo '</tbody></table>';
} else {
    echo '<div class="alert alert-danger">La tabla proveedores NO existe</div>';
}

echo '</div></div>';

// 2. Verificar estructura de la tabla categorias_proveedor
echo '<div class="card mb-4">
    <div class="card-header">
        <h3>2. Estructura de la tabla categorias_proveedor</h3>
    </div>
    <div class="card-body">';

if (Schema::hasTable('categorias_proveedor')) {
    echo '<div class="alert alert-success">La tabla categorias_proveedor existe</div>';
    
    // Contar categorías
    $totalCategorias = DB::table('categorias_proveedor')->count();
    echo '<div class="alert alert-info">Total de categorías en la base de datos: ' . $totalCategorias . '</div>';
    
    // Listar categorías
    $categorias = DB::table('categorias_proveedor')->get();
    
    echo '<h5 class="mt-3">Categorías disponibles:</h5>';
    echo '<table class="table table-sm table-striped">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Creado</th>
                <th>Actualizado</th>
            </tr>
        </thead>
        <tbody>';
    
    foreach ($categorias as $cat) {
        echo '<tr>
            <td>' . $cat->id . '</td>
            <td>' . $cat->nombre . '</td>
            <td>' . $cat->created_at . '</td>
            <td>' . $cat->updated_at . '</td>
        </tr>';
    }
    
    echo '</tbody></table>';
} else {
    echo '<div class="alert alert-danger">La tabla categorias_proveedor NO existe</div>';
}

echo '</div></div>';

// 3. Mostrar proveedores con sus categorías
echo '<div class="card mb-4">
    <div class="card-header">
        <h3>3. Proveedores y sus categorías</h3>
    </div>
    <div class="card-body">';

$proveedores = Proveedor::with('categoria')->get();

echo '<div class="alert alert-info">Total de proveedores: ' . count($proveedores) . '</div>';

echo '<table class="table table-sm table-striped">
    <thead>
        <tr>
            <th>ID</th>
            <th>Nombre</th>
            <th>RFC</th>
            <th>ID Categoría</th>
            <th>Nombre Categoría</th>
        </tr>
    </thead>
    <tbody>';

foreach ($proveedores as $p) {
    echo '<tr>
        <td>' . $p->id . '</td>
        <td>' . $p->razon_social . '</td>
        <td>' . $p->rfc . '</td>
        <td>' . ($p->categoria_proveedor_id ?: '<span class="text-muted">Sin categoría</span>') . '</td>
        <td>' . ($p->categoria ? $p->categoria->nombre : '<span class="text-muted">Sin categoría</span>') . '</td>
    </tr>';
}

echo '</tbody></table>';

echo '</div></div>';

// 4. Herramienta de prueba
echo '<div class="card mb-4">
    <div class="card-header">
        <h3>4. Herramienta de prueba de actualización</h3>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <form id="test-form">
                    <div class="form-group">
                        <label for="test-proveedor-id">Seleccionar proveedor:</label>
                        <select id="test-proveedor-id" class="form-control">
                            <option value="">-- Seleccionar proveedor --</option>';

foreach ($proveedores as $p) {
    echo '<option value="' . $p->id . '">' . $p->razon_social . ' (' . $p->rfc . ')</option>';
}

echo '</select>
                    </div>
                    <div class="form-group">
                        <label for="test-categoria-id">Seleccionar categoría nueva:</label>
                        <select id="test-categoria-id" class="form-control">
                            <option value="">-- Seleccionar categoría --</option>';

foreach ($categorias as $cat) {
    echo '<option value="' . $cat->id . '">' . $cat->nombre . '</option>';
}

echo '</select>
                    </div>
                    <button type="button" id="btn-test-update" class="btn btn-primary">Probar actualización</button>
                </form>
            </div>
            <div class="col-md-6">
                <div id="test-result">
                    <div class="alert alert-secondary">
                        <h5>Resultados de la prueba</h5>
                        <p>Selecciona un proveedor y una categoría, luego presiona el botón para probar la actualización.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>';

// Incluir información del sistema
echo '<div class="card mb-4">
    <div class="card-header">
        <h3>5. Información del sistema</h3>
    </div>
    <div class="card-body">
        <table class="table table-sm">
            <tbody>
                <tr>
                    <th>Laravel Version</th>
                    <td>' . app()->version() . '</td>
                </tr>
                <tr>
                    <th>PHP Version</th>
                    <td>' . phpversion() . '</td>
                </tr>
                <tr>
                    <th>Base de datos</th>
                    <td>' . DB::connection()->getDatabaseName() . ' (' . config('database.connections.' . config('database.default') . '.driver') . ')</td>
                </tr>
                <tr>
                    <th>Sesión CSRF Token</th>
                    <td>' . csrf_token() . '</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>';

// Agregar meta CSRF para que funcione la prueba
echo '<meta name="csrf-token" content="' . csrf_token() . '">';

// Cerrar la salida HTML
echo mostrarPie();
