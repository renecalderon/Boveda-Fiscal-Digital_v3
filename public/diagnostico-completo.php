<?php
/**
 * Script para diagnosticar problemas con documentos y categorías desde línea de comandos
 * Ejecutar: php public/diagnostico-completo.php
 */

// Inicializar Laravel sin output HTML
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Detectar si se ejecuta en CLI o Web
$isCli = php_sapi_name() === 'cli';

if (!$isCli) {
    // Si se ejecuta vía web, mostrar HTML
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html>
    <html>
    <head>
        <title>Diagnóstico Completo - Documentos y Categorías</title>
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
            .result-box {
                padding: 15px;
                margin-bottom: 20px;
                border-radius: 5px;
            }
            .result-success {
                background-color: #d4edda;
                border: 1px solid #c3e6cb;
            }
            .result-error {
                background-color: #f8d7da;
                border: 1px solid #f5c6cb;
            }
            .result-warning {
                background-color: #fff3cd;
                border: 1px solid #ffeeba;
            }
            .solution-box {
                background-color: #e7f3fe;
                border-left: 4px solid #2196F3;
                padding: 15px;
                margin: 15px 0;
            }
        </style>
    </head>
    <body>
    <h1>Diagnóstico Completo - Sistema de Documentos por Categoría</h1>';
} else {
    // Mostrar banner en CLI
    echo "\n";
    echo "=======================================================\n";
    echo "DIAGNÓSTICO COMPLETO - SISTEMA DE DOCUMENTOS Y CATEGORÍAS\n";
    echo "=======================================================\n\n";
}

// Función para mostrar mensajes según el modo
function showMessage($message, $type = 'info', $section = '') {
    global $isCli;
    
    if ($isCli) {
        $prefix = '';
        switch ($type) {
            case 'error':
                $prefix = "[ERROR] ";
                break;
            case 'warning':
                $prefix = "[ADVERTENCIA] ";
                break;
            case 'success':
                $prefix = "[OK] ";
                break;
            default:
                $prefix = "[INFO] ";
                break;
        }
        
        if ($section) {
            echo "--- $section ---\n";
        }
        
        echo $prefix . $message . "\n";
    } else {
        $class = '';
        switch ($type) {
            case 'error':
                $class = 'error';
                break;
            case 'warning':
                $class = 'warning';
                break;
            case 'success':
                $class = 'success';
                break;
            default:
                $class = 'info';
                break;
        }
        
        if ($section) {
            echo "<h2>$section</h2>";
        }
        
        echo "<p class=\"$class\">$message</p>";
    }
}

// Función para mostrar resultados
function showResult($title, $results, $success = true) {
    global $isCli;
    
    if ($isCli) {
        echo "\n=== $title ===\n";
        
        foreach ($results as $result) {
            $prefix = $result['success'] ? "[✓] " : "[✗] ";
            echo $prefix . $result['message'] . "\n";
            
            if (!empty($result['details'])) {
                echo "    " . $result['details'] . "\n";
            }
        }
        
        echo "\n";
    } else {
        $resultClass = $success ? 'result-success' : 'result-error';
        
        echo "<div class=\"result-box $resultClass\">";
        echo "<h3>$title</h3>";
        echo "<ul>";
        
        foreach ($results as $result) {
            $itemClass = $result['success'] ? 'success' : 'error';
            echo "<li class=\"$itemClass\">" . $result['message'];
            
            if (!empty($result['details'])) {
                echo " <span style=\"font-size:0.9em\">(" . $result['details'] . ")</span>";
            }
            
            echo "</li>";
        }
        
        echo "</ul>";
        echo "</div>";
    }
}

// Función para mostrar soluciones
function showSolution($title, $steps) {
    global $isCli;
    
    if ($isCli) {
        echo "\n--- SOLUCIÓN: $title ---\n";
        
        foreach ($steps as $index => $step) {
            echo ($index + 1) . ". " . $step . "\n";
        }
        
        echo "\n";
    } else {
        echo "<div class=\"solution-box\">";
        echo "<h3>SOLUCIÓN: $title</h3>";
        echo "<ol>";
        
        foreach ($steps as $step) {
            echo "<li>" . $step . "</li>";
        }
        
        echo "</ol>";
        echo "</div>";
    }
}

// Iniciar diagnóstico
showMessage("Iniciando diagnóstico completo del sistema de documentos y categorías...", "info", "Información General");

// 1. Verificar tablas en la base de datos
showMessage("Verificando estructura de la base de datos...", "info");

$tablas = [
    'categorias_proveedores',
    'tipo_documentos',
    'categoria_documento_requisitos'
];

$resultadosTablas = [];
$todasLasTablas = true;

foreach ($tablas as $tabla) {
    try {
        $existe = DB::select("SHOW TABLES LIKE '{$tabla}'");
        $existe = !empty($existe);
        
        $resultadosTablas[] = [
            'success' => $existe,
            'message' => "Tabla {$tabla}" . ($existe ? " existe" : " no existe"),
            'details' => $existe ? "" : "Esta tabla es necesaria para el funcionamiento del sistema"
        ];
        
        $todasLasTablas = $todasLasTablas && $existe;
    } catch (Exception $e) {
        $resultadosTablas[] = [
            'success' => false,
            'message' => "Error al verificar la tabla {$tabla}",
            'details' => $e->getMessage()
        ];
        $todasLasTablas = false;
    }
}

showResult("Tablas de la base de datos", $resultadosTablas, $todasLasTablas);

// 2. Verificar modelos
showMessage("Verificando modelos...", "info", "Modelos");

$modelos = [
    'CategoriaProveedor' => ['app/Models/CategoriaProveedor.php', 'app/CategoriaProveedor.php'],
    'TipoDocumento' => ['app/Models/TipoDocumento.php', 'app/TipoDocumento.php'],
    'CategoriaDocumentoRequisito' => ['app/Models/CategoriaDocumentoRequisito.php', 'app/CategoriaDocumentoRequisito.php']
];

$resultadosModelos = [];
$todosLosModelos = true;

foreach ($modelos as $modelo => $rutas) {
    $encontrado = false;
    $rutaEncontrada = '';
    
    foreach ($rutas as $ruta) {
        if (file_exists(base_path($ruta))) {
            $encontrado = true;
            $rutaEncontrada = $ruta;
            break;
        }
    }
    
    if ($encontrado) {
        $content = file_get_contents(base_path($rutaEncontrada));
        
        // Verificar si contiene la palabra "class" y el nombre del modelo
        $esModeloValido = strpos($content, 'class ' . $modelo) !== false;
        
        $resultadosModelos[] = [
            'success' => $esModeloValido,
            'message' => "Modelo {$modelo}" . ($esModeloValido ? " encontrado y válido" : " encontrado pero podría no ser válido"),
            'details' => "Ruta: {$rutaEncontrada}"
        ];
        
        $todosLosModelos = $todosLosModelos && $esModeloValido;
    } else {
        $resultadosModelos[] = [
            'success' => false,
            'message' => "Modelo {$modelo} no encontrado",
            'details' => "Archivos buscados: " . implode(", ", $rutas)
        ];
        $todosLosModelos = false;
    }
}

showResult("Modelos del sistema", $resultadosModelos, $todosLosModelos);

// 3. Verificar relaciones en modelos
showMessage("Verificando relaciones entre modelos...", "info");

$relaciones = [
    'CategoriaProveedor->requisitos' => [
        'app/Models/CategoriaProveedor.php' => 'public function requisitos',
        'app/CategoriaProveedor.php' => 'public function requisitos',
    ],
    'TipoDocumento->requisitos' => [
        'app/Models/TipoDocumento.php' => 'public function requisitos',
        'app/TipoDocumento.php' => 'public function requisitos',
    ],
    'CategoriaDocumentoRequisito->documento' => [
        'app/Models/CategoriaDocumentoRequisito.php' => 'public function documento',
        'app/CategoriaDocumentoRequisito.php' => 'public function documento',
    ],
    'CategoriaDocumentoRequisito->categoria' => [
        'app/Models/CategoriaDocumentoRequisito.php' => 'public function categoria',
        'app/CategoriaDocumentoRequisito.php' => 'public function categoria',
    ]
];

$resultadosRelaciones = [];
$todasLasRelaciones = true;

foreach ($relaciones as $relacion => $archivos) {
    $encontrado = false;
    
    foreach ($archivos as $archivo => $buscar) {
        if (file_exists(base_path($archivo))) {
            $content = file_get_contents(base_path($archivo));
            if (strpos($content, $buscar) !== false) {
                $encontrado = true;
                break;
            }
        }
    }
    
    $resultadosRelaciones[] = [
        'success' => $encontrado,
        'message' => "Relación {$relacion}" . ($encontrado ? " encontrada" : " no encontrada"),
        'details' => $encontrado ? "" : "Esta relación es necesaria para el funcionamiento del sistema"
    ];
    
    $todasLasRelaciones = $todasLasRelaciones && $encontrado;
}

showResult("Relaciones entre modelos", $resultadosRelaciones, $todasLasRelaciones);

// 4. Verificar datos en las tablas
showMessage("Verificando datos en las tablas...", "info", "Datos");

$resultadosDatos = [];
$datosCorrrectos = true;

try {
    // Contar registros en cada tabla
    $categorias = DB::table('categorias_proveedores')->count();
    $documentos = DB::table('tipo_documentos')->count();
    $requisitos = DB::table('categoria_documento_requisitos')->count();
    
    $resultadosDatos[] = [
        'success' => $categorias > 0,
        'message' => "Tabla categorias_proveedores" . ($categorias > 0 ? " tiene {$categorias} registros" : " está vacía"),
        'details' => $categorias === 0 ? "Se requieren categorías para que funcione el sistema" : ""
    ];
    
    $resultadosDatos[] = [
        'success' => $documentos > 0,
        'message' => "Tabla tipo_documentos" . ($documentos > 0 ? " tiene {$documentos} registros" : " está vacía"),
        'details' => $documentos === 0 ? "Se requieren tipos de documentos para que funcione el sistema" : ""
    ];
    
    $resultadosDatos[] = [
        'success' => $requisitos > 0,
        'message' => "Tabla categoria_documento_requisitos" . ($requisitos > 0 ? " tiene {$requisitos} registros" : " está vacía"),
        'details' => $requisitos === 0 ? "Se requieren requisitos para que las categorías muestren documentos" : ""
    ];
    
    $datosCorrrectos = $categorias > 0 && $documentos > 0 && $requisitos > 0;
    
    // Verificar categorías sin requisitos
    if ($categorias > 0 && $requisitos > 0) {
        $categoriasIds = DB::table('categorias_proveedores')->pluck('id')->toArray();
        $categoriasConRequisitos = DB::table('categoria_documento_requisitos')->select('categoria_id')->distinct()->pluck('categoria_id')->toArray();
        $categoriasSinRequisitos = array_diff($categoriasIds, $categoriasConRequisitos);
        
        if (!empty($categoriasSinRequisitos)) {
            $resultadosDatos[] = [
                'success' => false,
                'message' => "Hay " . count($categoriasSinRequisitos) . " categorías sin requisitos configurados",
                'details' => "IDs: " . implode(', ', $categoriasSinRequisitos)
            ];
            $datosCorrrectos = false;
        } else {
            $resultadosDatos[] = [
                'success' => true,
                'message' => "Todas las categorías tienen al menos un requisito configurado",
                'details' => ""
            ];
        }
    }
    
    // Verificar requisitos con documentos inexistentes
    if ($requisitos > 0) {
        $requisitosSinDocumentos = DB::table('categoria_documento_requisitos as cdr')
            ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
            ->whereNull('td.id')
            ->count();
            
        $resultadosDatos[] = [
            'success' => $requisitosSinDocumentos === 0,
            'message' => $requisitosSinDocumentos === 0 ? 
                "Todos los requisitos referencian documentos válidos" : 
                "Hay {$requisitosSinDocumentos} requisitos que referencian documentos inexistentes",
            'details' => $requisitosSinDocumentos > 0 ? 
                "Esto causará problemas al cargar los documentos" : ""
        ];
        
        $datosCorrrectos = $datosCorrrectos && ($requisitosSinDocumentos === 0);
    }
    
} catch (Exception $e) {
    $resultadosDatos[] = [
        'success' => false,
        'message' => "Error al verificar los datos: " . $e->getMessage(),
        'details' => ""
    ];
    $datosCorrrectos = false;
}

showResult("Datos en las tablas", $resultadosDatos, $datosCorrrectos);

// 5. Verificar controlador
showMessage("Verificando el controlador de proveedores...", "info", "Controlador");

$resultadosControlador = [];
$controladorCorrecto = true;

$controladorPath = app_path('Http/Controllers/ProveedorController.php');

if (file_exists($controladorPath)) {
    $controladorContent = file_get_contents($controladorPath);
    
    // Verificar si existe el método getDocumentosPorCategoria
    $tieneMetodo = strpos($controladorContent, 'function getDocumentosPorCategoria') !== false;
    
    $resultadosControlador[] = [
        'success' => $tieneMetodo,
        'message' => $tieneMetodo ? 
            "El método getDocumentosPorCategoria existe en el controlador" : 
            "El método getDocumentosPorCategoria no existe en el controlador",
        'details' => !$tieneMetodo ? "Este método es necesario para cargar los documentos" : ""
    ];
    
    // Si tiene el método, verificar si usa eager loading
    if ($tieneMetodo) {
        $usaEagerLoading = strpos($controladorContent, 'with(\'documento\')') !== false || 
                          strpos($controladorContent, 'with("documento")') !== false;
                          
        $resultadosControlador[] = [
            'success' => $usaEagerLoading,
            'message' => $usaEagerLoading ? 
                "El método utiliza eager loading para la relación documento" : 
                "El método no utiliza eager loading para la relación documento",
            'details' => !$usaEagerLoading ? "Se recomienda usar eager loading para mejorar el rendimiento" : ""
        ];
    }
    
    $controladorCorrecto = $tieneMetodo && (isset($usaEagerLoading) ? $usaEagerLoading : false);
} else {
    $resultadosControlador[] = [
        'success' => false,
        'message' => "No se encontró el archivo del controlador ProveedorController.php",
        'details' => "Ruta buscada: " . $controladorPath
    ];
    $controladorCorrecto = false;
}

showResult("Controlador de proveedores", $resultadosControlador, $controladorCorrecto);

// 6. Verificar vista parcial
showMessage("Verificando la vista parcial de documentos...", "info", "Vista");

$resultadosVista = [];
$vistaCorrrecta = true;

$vistaPath = resource_path('views/proveedores/partials/documentos.blade.php');

if (file_exists($vistaPath)) {
    $vistaContent = file_get_contents($vistaPath);
    
    // Verificar si la vista verifica si hay requisitos
    $verificaRequisitos = strpos($vistaContent, '$requisitos->count()') !== false || 
                         strpos($vistaContent, 'count($requisitos)') !== false;
    
    $resultadosVista[] = [
        'success' => $verificaRequisitos,
        'message' => $verificaRequisitos ? 
            "La vista verifica si hay requisitos" : 
            "La vista no verifica si hay requisitos",
        'details' => !$verificaRequisitos ? "Se recomienda verificar si hay requisitos antes de iterar" : ""
    ];
    
    // Verificar si la vista accede a la propiedad documento
    $accederDocumento = strpos($vistaContent, '$requisito->documento') !== false;
    
    $resultadosVista[] = [
        'success' => $accederDocumento,
        'message' => $accederDocumento ? 
            "La vista accede a la propiedad documento" : 
            "La vista no accede a la propiedad documento",
        'details' => !$accederDocumento ? "Esto puede indicar que no se usa la relación correctamente" : ""
    ];
    
    // Verificar si la vista verifica si existe el documento
    $verificaDocumento = strpos($vistaContent, 'if($requisito->documento)') !== false || 
                        strpos($vistaContent, 'if ($requisito->documento)') !== false || 
                        strpos($vistaContent, 'if(isset($requisito->documento))') !== false || 
                        strpos($vistaContent, 'if (isset($requisito->documento))') !== false;
    
    $resultadosVista[] = [
        'success' => $verificaDocumento,
        'message' => $verificaDocumento ? 
            "La vista verifica si existe el documento antes de acceder" : 
            "La vista no verifica si existe el documento antes de acceder",
        'details' => !$verificaDocumento ? "Esto puede causar errores si la relación no está cargada" : ""
    ];
    
    $vistaCorrrecta = $verificaRequisitos && $accederDocumento && $verificaDocumento;
} else {
    $resultadosVista[] = [
        'success' => false,
        'message' => "No se encontró la vista parcial documentos.blade.php",
        'details' => "Ruta buscada: " . $vistaPath
    ];
    $vistaCorrrecta = false;
}

showResult("Vista parcial de documentos", $resultadosVista, $vistaCorrrecta);

// 7. Probar una categoría específica para diagnóstico final
showMessage("Realizando prueba con categoría específica...", "info", "Prueba Práctica");

// Intentar con la categoría 1 o la primera disponible
try {
    // Obtener primera categoría disponible
    $categoria = DB::table('categorias_proveedores')->first();
    
    if (!$categoria) {
        showMessage("No hay categorías disponibles para realizar una prueba práctica.", "warning");
    } else {
        $categoriaId = $categoria->id;
        
        // Contar requisitos para esta categoría
        $numRequisitos = DB::table('categoria_documento_requisitos')
            ->where('categoria_id', $categoriaId)
            ->count();
        
        if ($numRequisitos === 0) {
            showMessage("La categoría {$categoria->nombre} (ID: {$categoriaId}) no tiene requisitos configurados.", "error");
            $soluciones = true;
        } else {
            showMessage("La categoría {$categoria->nombre} (ID: {$categoriaId}) tiene {$numRequisitos} requisitos configurados.", "success");
            
            // Verificar si los requisitos tienen documentos válidos
            $requisitosSinDocumentos = DB::table('categoria_documento_requisitos as cdr')
                ->leftJoin('tipo_documentos as td', 'cdr.documento_id', '=', 'td.id')
                ->where('cdr.categoria_id', $categoriaId)
                ->whereNull('td.id')
                ->count();
                
            if ($requisitosSinDocumentos > 0) {
                showMessage("La categoría tiene {$requisitosSinDocumentos} requisitos que apuntan a documentos inexistentes.", "error");
                $soluciones = true;
            } else {
                showMessage("Todos los requisitos de la categoría apuntan a documentos válidos.", "success");
                
                // Intentar usar el modelo para cargar los requisitos
                try {
                    use App\Models\CategoriaProveedor;
                    use App\Models\CategoriaDocumentoRequisito;
                    
                    // Intentar cargar con el modelo
                    $requisitos = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId)->get();
                    
                    if ($requisitos->isEmpty()) {
                        showMessage("No se pudieron cargar requisitos usando el modelo.", "error");
                        $soluciones = true;
                    } else {
                        showMessage("Se cargaron " . $requisitos->count() . " requisitos usando el modelo.", "success");
                        
                        // Verificar si se puede acceder a la relación documento
                        $tienenDocumento = 0;
                        
                        foreach ($requisitos as $requisito) {
                            if (isset($requisito->documento)) {
                                $tienenDocumento++;
                            }
                        }
                        
                        if ($tienenDocumento === 0) {
                            showMessage("Ninguno de los requisitos tiene la relación 'documento' cargada.", "error");
                            $soluciones = true;
                        } else if ($tienenDocumento < $requisitos->count()) {
                            showMessage("Solo {$tienenDocumento} de " . $requisitos->count() . " requisitos tienen la relación 'documento' cargada.", "warning");
                            $soluciones = true;
                        } else {
                            showMessage("Todos los requisitos tienen la relación 'documento' cargada correctamente.", "success");
                        }
                        
                        // Intentar con eager loading
                        $requisitosEager = CategoriaDocumentoRequisito::with('documento')
                            ->where('categoria_id', $categoriaId)
                            ->get();
                            
                        $tienenDocumentoEager = 0;
                        foreach ($requisitosEager as $requisito) {
                            if (isset($requisito->documento)) {
                                $tienenDocumentoEager++;
                            }
                        }
                        
                        if ($tienenDocumentoEager === 0) {
                            showMessage("Ninguno de los requisitos tiene la relación 'documento' cargada con eager loading.", "error");
                            $soluciones = true;
                        } else if ($tienenDocumentoEager < $requisitosEager->count()) {
                            showMessage("Solo {$tienenDocumentoEager} de " . $requisitosEager->count() . " requisitos tienen la relación 'documento' cargada con eager loading.", "warning");
                            $soluciones = true;
                        } else {
                            showMessage("Todos los requisitos tienen la relación 'documento' cargada correctamente con eager loading.", "success");
                        }
                    }
                } catch (Exception $e) {
                    showMessage("Error al usar el modelo: " . $e->getMessage(), "error");
                    $soluciones = true;
                }
            }
        }
    }
} catch (Exception $e) {
    showMessage("Error al realizar la prueba práctica: " . $e->getMessage(), "error");
    $soluciones = true;
}

// 8. Mostrar soluciones según los problemas encontrados
showMessage("Evaluando resultados y generando soluciones...", "info", "Soluciones");

// Soluciones para problemas en las tablas
if (!$todasLasTablas) {
    showSolution("Crear tablas faltantes", [
        "Ejecute las migraciones de Laravel con el comando: php artisan migrate",
        "Si las migraciones no existen, cree las tablas manualmente según la estructura requerida",
        "Verifique la estructura de la base de datos con phpMyAdmin o alguna otra herramienta de gestión de bases de datos"
    ]);
}

// Soluciones para problemas en los modelos
if (!$todosLosModelos || !$todasLasRelaciones) {
    showSolution("Corregir modelos y relaciones", [
        "Asegúrese de que existen los siguientes modelos: CategoriaProveedor, TipoDocumento y CategoriaDocumentoRequisito",
        "Agregue las relaciones faltantes a los modelos según el siguiente patrón:"
    ]);
    
    // Mostrar ejemplo de código para los modelos
    if (!$isCli) {
        echo '<div class="code-block">';
        echo '<h4>Modelo CategoriaProveedor</h4>';
        echo '<pre>';
        echo "namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class CategoriaProveedor extends Model
{
    protected \$table = 'categorias_proveedores';
    
    /**
     * Obtiene los requisitos de documentos para esta categoría.
     */
    public function requisitos()
    {
        return \$this->hasMany(CategoriaDocumentoRequisito::class, 'categoria_id');
    }
}";
        echo '</pre>';
        
        echo '<h4>Modelo TipoDocumento</h4>';
        echo '<pre>';
        echo "namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class TipoDocumento extends Model
{
    protected \$table = 'tipo_documentos';
    
    /**
     * Obtiene los requisitos asociados a este tipo de documento.
     */
    public function requisitos()
    {
        return \$this->hasMany(CategoriaDocumentoRequisito::class, 'documento_id');
    }
}";
        echo '</pre>';
        
        echo '<h4>Modelo CategoriaDocumentoRequisito</h4>';
        echo '<pre>';
        echo "namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class CategoriaDocumentoRequisito extends Model
{
    protected \$table = 'categoria_documento_requisitos';
    
    /**
     * Obtiene el tipo de documento asociado con este requisito.
     */
    public function documento()
    {
        return \$this->belongsTo(TipoDocumento::class, 'documento_id');
    }
    
    /**
     * Obtiene la categoría asociada con este requisito.
     */
    public function categoria()
    {
        return \$this->belongsTo(CategoriaProveedor::class, 'categoria_id');
    }
}";
        echo '</pre>';
        echo '</div>';
    } else {
        echo "\nModelo CategoriaProveedor:\n";
        echo "namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class CategoriaProveedor extends Model
{
    protected \$table = 'categorias_proveedores';
    
    /**
     * Obtiene los requisitos de documentos para esta categoría.
     */
    public function requisitos()
    {
        return \$this->hasMany(CategoriaDocumentoRequisito::class, 'categoria_id');
    }
}\n\n";

        echo "Modelo TipoDocumento:\n";
        echo "namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class TipoDocumento extends Model
{
    protected \$table = 'tipo_documentos';
    
    /**
     * Obtiene los requisitos asociados a este tipo de documento.
     */
    public function requisitos()
    {
        return \$this->hasMany(CategoriaDocumentoRequisito::class, 'documento_id');
    }
}\n\n";

        echo "Modelo CategoriaDocumentoRequisito:\n";
        echo "namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class CategoriaDocumentoRequisito extends Model
{
    protected \$table = 'categoria_documento_requisitos';
    
    /**
     * Obtiene el tipo de documento asociado con este requisito.
     */
    public function documento()
    {
        return \$this->belongsTo(TipoDocumento::class, 'documento_id');
    }
    
    /**
     * Obtiene la categoría asociada con este requisito.
     */
    public function categoria()
    {
        return \$this->belongsTo(CategoriaProveedor::class, 'categoria_id');
    }
}\n\n";
    }
}

// Soluciones para problemas en los datos
if (!$datosCorrrectos) {
    showSolution("Corregir datos en la base de datos", [
        "Asegúrese de que existen categorías de proveedores en la tabla categorias_proveedores",
        "Verifique que haya tipos de documentos en la tabla tipo_documentos",
        "Configure requisitos para cada categoría en la tabla categoria_documento_requisitos",
        "Utilice la herramienta verificar-tablas.php para identificar categorías sin requisitos",
        "Use la herramienta generar-datos.php para crear requisitos para categorías específicas"
    ]);
}

// Soluciones para problemas en el controlador
if (!$controladorCorrecto) {
    showSolution("Corregir el controlador ProveedorController", [
        "Asegúrese de que existe el método getDocumentosPorCategoria en el controlador",
        "Implemente eager loading para cargar la relación documento en los requisitos",
        "Agregue manejo de errores adecuado al método"
    ]);
    
    // Mostrar ejemplo de código para el controlador
    if (!$isCli) {
        echo '<div class="code-block">';
        echo '<h4>Método getDocumentosPorCategoria del controlador</h4>';
        echo '<pre>';
        echo "public function getDocumentosPorCategoria(Request \$request)
{
    try {
        \$categoriaId = \$request->get('categoria_id');
        \$tipoPersona = \$request->get('tipo_persona');

        // Registrar los parámetros recibidos para diagnóstico
        \\Log::info(\"getDocumentosPorCategoria: categoría={\$categoriaId}, tipo_persona={\$tipoPersona}\");
        
        // Obtener la categoría 
        \$categoria = CategoriaProveedor::find(\$categoriaId);
        if (!\$categoria) {
            \\Log::error(\"Categoría no encontrada: {\$categoriaId}\");
            return response()->json(['error' => 'Categoría no encontrada'], 404);
        }
        
        // Consultar los requisitos con eager loading de la relación documento
        \$requisitos = CategoriaDocumentoRequisito::with('documento')
            ->where('categoria_id', \$categoriaId);
            
        // Filtrar por tipo de persona si se especifica
        if (\$tipoPersona) {
            \$requisitos->where(function(\$query) use (\$tipoPersona) {
                \$query->where('aplica_a', \$tipoPersona)
                      ->orWhere('aplica_a', 'ambos')
                      ->orWhereNull('aplica_a');
            });
        }
        
        \$requisitos = \$requisitos->get();
        
        // Registrar cantidad de resultados
        \\Log::info(\"Requisitos encontrados: \" . \$requisitos->count());
        
        // Verificar si todos los requisitos tienen documento asociado
        foreach (\$requisitos as \$req) {
            if (!\$req->documento) {
                \\Log::warning(\"Requisito ID {\$req->id} no tiene documento asociado (documento_id: {\$req->documento_id})\");
            }
        }
        
        return view('proveedores.partials.documentos', [
            'requisitos' => \$requisitos,
            'debug' => true
        ])->render();
    } catch (\\Exception \$e) {
        \\Log::error(\"Error en getDocumentosPorCategoria: \" . \$e->getMessage() . \"\\n\" . \$e->getTraceAsString());
        return response()->json(['error' => \$e->getMessage()], 500);
    }
}";
        echo '</pre>';
        echo '</div>';
    } else {
        echo "\nMétodo getDocumentosPorCategoria del controlador:\n";
        echo "public function getDocumentosPorCategoria(Request \$request)
{
    try {
        \$categoriaId = \$request->get('categoria_id');
        \$tipoPersona = \$request->get('tipo_persona');

        // Registrar los parámetros recibidos para diagnóstico
        \\Log::info(\"getDocumentosPorCategoria: categoría={\$categoriaId}, tipo_persona={\$tipoPersona}\");
        
        // Obtener la categoría 
        \$categoria = CategoriaProveedor::find(\$categoriaId);
        if (!\$categoria) {
            \\Log::error(\"Categoría no encontrada: {\$categoriaId}\");
            return response()->json(['error' => 'Categoría no encontrada'], 404);
        }
        
        // Consultar los requisitos con eager loading de la relación documento
        \$requisitos = CategoriaDocumentoRequisito::with('documento')
            ->where('categoria_id', \$categoriaId);
            
        // Filtrar por tipo de persona si se especifica
        if (\$tipoPersona) {
            \$requisitos->where(function(\$query) use (\$tipoPersona) {
                \$query->where('aplica_a', \$tipoPersona)
                      ->orWhere('aplica_a', 'ambos')
                      ->orWhereNull('aplica_a');
            });
        }
        
        \$requisitos = \$requisitos->get();
        
        // Registrar cantidad de resultados
        \\Log::info(\"Requisitos encontrados: \" . \$requisitos->count());
        
        // Verificar si todos los requisitos tienen documento asociado
        foreach (\$requisitos as \$req) {
            if (!\$req->documento) {
                \\Log::warning(\"Requisito ID {\$req->id} no tiene documento asociado (documento_id: {\$req->documento_id})\");
            }
        }
        
        return view('proveedores.partials.documentos', [
            'requisitos' => \$requisitos,
            'debug' => true
        ])->render();
    } catch (\\Exception \$e) {
        \\Log::error(\"Error en getDocumentosPorCategoria: \" . \$e->getMessage() . \"\\n\" . \$e->getTraceAsString());
        return response()->json(['error' => \$e->getMessage()], 500);
    }
}\n\n";
    }
}

// Soluciones para problemas en la vista
if (!$vistaCorrrecta) {
    showSolution("Corregir la vista parcial de documentos", [
        "Asegúrese de que la vista verifica si hay requisitos antes de iterar sobre ellos",
        "Verifique si la relación documento está cargada antes de acceder a ella",
        "Muestre un mensaje adecuado cuando no haya requisitos"
    ]);
    
    // Mostrar ejemplo de código para la vista
    if (!$isCli) {
        echo '<div class="code-block">';
        echo '<h4>Vista parcial documentos.blade.php</h4>';
        echo '<pre>';
        echo "{{-- resources/views/proveedores/partials/documentos.blade.php --}}
@if(isset(\$debug) && \$debug)
    <div style=\"background: #f5f5f5; padding: 10px; margin-bottom: 15px; border-radius: 5px;\">
        <h5>Diagnóstico:</h5>
        <p>Requisitos cargados: {{ \$requisitos->count() }}</p>
        @foreach(\$requisitos as \$req)
            <div>
                - ID: {{ \$req->id }}, 
                Documento ID: {{ \$req->documento_id }}, 
                Documento: {{ \$req->documento ? \$req->documento->nombre : 'NO ENCONTRADO' }}
            </div>
        @endforeach
    </div>
@endif

@if(\$requisitos->count() > 0)
    <div class=\"row\">
        @foreach(\$requisitos as \$requisito)
            @if(\$requisito->documento)
                <div class=\"col-md-6 mb-3\">
                    <div class=\"card\">
                        <div class=\"card-body\">
                            <h5 class=\"card-title\">{{ \$requisito->documento->nombre }}</h5>
                            <p class=\"card-text\">
                                @if(\$requisito->es_obligatorio)
                                    <span class=\"badge bg-danger\">Obligatorio</span>
                                @else
                                    <span class=\"badge bg-secondary\">Opcional</span>
                                @endif
                            </p>
                            <div class=\"form-group\">
                                <input type=\"file\" class=\"form-control\" name=\"documentos[{{ \$requisito->documento->id }}]\" 
                                    {{ \$requisito->es_obligatorio ? 'required' : '' }}>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class=\"col-md-6 mb-3\">
                    <div class=\"card bg-warning\">
                        <div class=\"card-body\">
                            <h5 class=\"card-title\">Error: Documento no encontrado</h5>
                            <p>ID requisito: {{ \$requisito->id }}, Documento ID: {{ \$requisito->documento_id }}</p>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@else
    <div class=\"alert alert-warning\">
        No hay documentos requeridos para esta categoría.
    </div>
@endif";
        echo '</pre>';
        echo '</div>';
    } else {
        echo "\nVista parcial documentos.blade.php:\n";
        echo "{{-- resources/views/proveedores/partials/documentos.blade.php --}}
@if(isset(\$debug) && \$debug)
    <div style=\"background: #f5f5f5; padding: 10px; margin-bottom: 15px; border-radius: 5px;\">
        <h5>Diagnóstico:</h5>
        <p>Requisitos cargados: {{ \$requisitos->count() }}</p>
        @foreach(\$requisitos as \$req)
            <div>
                - ID: {{ \$req->id }}, 
                Documento ID: {{ \$req->documento_id }}, 
                Documento: {{ \$req->documento ? \$req->documento->nombre : 'NO ENCONTRADO' }}
            </div>
        @endforeach
    </div>
@endif

@if(\$requisitos->count() > 0)
    <div class=\"row\">
        @foreach(\$requisitos as \$requisito)
            @if(\$requisito->documento)
                <div class=\"col-md-6 mb-3\">
                    <div class=\"card\">
                        <div class=\"card-body\">
                            <h5 class=\"card-title\">{{ \$requisito->documento->nombre }}</h5>
                            <p class=\"card-text\">
                                @if(\$requisito->es_obligatorio)
                                    <span class=\"badge bg-danger\">Obligatorio</span>
                                @else
                                    <span class=\"badge bg-secondary\">Opcional</span>
                                @endif
                            </p>
                            <div class=\"form-group\">
                                <input type=\"file\" class=\"form-control\" name=\"documentos[{{ \$requisito->documento->id }}]\" 
                                    {{ \$requisito->es_obligatorio ? 'required' : '' }}>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class=\"col-md-6 mb-3\">
                    <div class=\"card bg-warning\">
                        <div class=\"card-body\">
                            <h5 class=\"card-title\">Error: Documento no encontrado</h5>
                            <p>ID requisito: {{ \$requisito->id }}, Documento ID: {{ \$requisito->documento_id }}</p>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@else
    <div class=\"alert alert-warning\">
        No hay documentos requeridos para esta categoría.
    </div>
@endif\n\n";
    }
}

// Conclusión del diagnóstico
if (!$isCli) {
    echo '<h2>Conclusión</h2>';
    
    if (!$todasLasTablas || !$todosLosModelos || !$todasLasRelaciones || !$datosCorrrectos || !$controladorCorrecto || !$vistaCorrrecta) {
        echo '<div class="result-box result-warning">';
        echo '<p>Se encontraron problemas que podrían estar causando que los documentos no se muestren al cambiar de categoría. Revise las soluciones proporcionadas anteriormente.</p>';
        
        // Resumen de los problemas encontrados
        echo '<h3>Resumen de problemas encontrados:</h3>';
        echo '<ul>';
        if (!$todasLasTablas) echo '<li>Problemas con las tablas de la base de datos</li>';
        if (!$todosLosModelos) echo '<li>Faltan modelos o no están correctamente definidos</li>';
        if (!$todasLasRelaciones) echo '<li>Las relaciones entre modelos no están correctamente definidas</li>';
        if (!$datosCorrrectos) echo '<li>Hay problemas con los datos en las tablas</li>';
        if (!$controladorCorrecto) echo '<li>El controlador no está correctamente implementado</li>';
        if (!$vistaCorrrecta) echo '<li>La vista parcial no está correctamente implementada</li>';
        echo '</ul>';
        
        echo '</div>';
    } else {
        echo '<div class="result-box result-success">';
        echo '<p>¡Felicidades! No se encontraron problemas evidentes en la estructura del sistema. Si aún tiene problemas, verifique el JavaScript en la vista de edición para asegurarse de que se está llamando correctamente al método getDocumentosPorCategoria.</p>';
        echo '</div>';
    }
    
    // Herramientas adicionales
    echo '<h2>Herramientas adicionales de diagnóstico</h2>';
    echo '<p>
        <a href="verificar-modelo.php" class="btn btn-primary">Verificar modelo</a>
        <a href="verificar-tablas.php" class="btn btn-primary">Verificar tablas</a>
        <a href="test-categoria-documentos.php" class="btn btn-primary">Probar categoría</a>
        <a href="test-logs.php" class="btn btn-primary">Analizar logs</a>
        <a href="generar-datos.php" class="btn btn-primary">Generar datos de prueba</a>
    </p>';
    
    echo '</body></html>';
} else {
    echo "\n=== CONCLUSIÓN ===\n\n";
    
    if (!$todasLasTablas || !$todosLosModelos || !$todasLasRelaciones || !$datosCorrrectos || !$controladorCorrecto || !$vistaCorrrecta) {
        echo "Se encontraron problemas que podrían estar causando que los documentos no se muestren al cambiar de categoría.\n";
        echo "Revise las soluciones proporcionadas anteriormente.\n\n";
        
        // Resumen de los problemas encontrados
        echo "Resumen de problemas encontrados:\n";
        if (!$todasLasTablas) echo "- Problemas con las tablas de la base de datos\n";
        if (!$todosLosModelos) echo "- Faltan modelos o no están correctamente definidos\n";
        if (!$todasLasRelaciones) echo "- Las relaciones entre modelos no están correctamente definidas\n";
        if (!$datosCorrrectos) echo "- Hay problemas con los datos en las tablas\n";
        if (!$controladorCorrecto) echo "- El controlador no está correctamente implementado\n";
        if (!$vistaCorrrecta) echo "- La vista parcial no está correctamente implementada\n";
    } else {
        echo "¡Felicidades! No se encontraron problemas evidentes en la estructura del sistema.\n";
        echo "Si aún tiene problemas, verifique el JavaScript en la vista de edición para asegurarse de que\n";
        echo "se está llamando correctamente al método getDocumentosPorCategoria.\n";
    }
    
    echo "\nHerramientas adicionales de diagnóstico (accesibles vía web):\n";
    echo "- verificar-modelo.php: Para verificar el modelo CategoriaDocumentoRequisito\n";
    echo "- verificar-tablas.php: Para verificar las tablas de la base de datos\n";
    echo "- test-categoria-documentos.php: Para probar una categoría específica\n";
    echo "- test-logs.php: Para analizar los logs del sistema\n";
    echo "- generar-datos.php: Para generar datos de prueba\n";
}
