<?php
/**
 * Script para verificar el modelo CategoriaDocumentoRequisito y sus relaciones
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CategoriaDocumentoRequisito;
use App\Models\TipoDocumento;

echo "<h1>Verificación de CategoriaDocumentoRequisito</h1>";

// Obtener un requisito específico o el primero en la base de datos
$requisito = null;
$requisitoId = $_GET['id'] ?? null;

if ($requisitoId) {
    echo "<p>Buscando requisito con ID: $requisitoId</p>";
    $requisito = CategoriaDocumentoRequisito::find($requisitoId);
} else {
    echo "<p>Buscando el primer requisito disponible...</p>";
    $requisito = CategoriaDocumentoRequisito::first();
}

if (!$requisito) {
    echo "<p style='color:red'>No se encontró ningún requisito. La tabla podría estar vacía.</p>";
    
    // Mostrar el total de registros
    $total = CategoriaDocumentoRequisito::count();
    echo "<p>Total de registros en la tabla: $total</p>";
    
    echo "<h2>Crear un nuevo requisito</h2>";
    
    // Obtener todas las categorías para un select
    $categorias = \App\Models\CategoriaProveedor::all();
    echo "<form method='post' action='test-requisito-crear.php'>";
    echo "<div style='margin-bottom: 10px'>";
    echo "<label>Categoría:</label>";
    echo "<select name='categoria_id'>";
    foreach ($categorias as $cat) {
        echo "<option value='{$cat->id}'>{$cat->nombre}</option>";
    }
    echo "</select>";
    echo "</div>";
    
    // Obtener todos los documentos para un select
    $documentos = TipoDocumento::all();
    echo "<div style='margin-bottom: 10px'>";
    echo "<label>Documento:</label>";
    echo "<select name='documento_id'>";
    foreach ($documentos as $doc) {
        echo "<option value='{$doc->id}'>{$doc->nombre}</option>";
    }
    echo "</select>";
    echo "</div>";
    
    // Otros campos
    echo "<div style='margin-bottom: 10px'>";
    echo "<label>Obligatorio:</label>";
    echo "<select name='es_obligatorio'>";
    echo "<option value='1'>Sí</option>";
    echo "<option value='0'>No</option>";
    echo "</select>";
    echo "</div>";
    
    echo "<div style='margin-bottom: 10px'>";
    echo "<label>Aplica a:</label>";
    echo "<select name='aplica_a'>";
    echo "<option value='ambos'>Ambos</option>";
    echo "<option value='fisica'>Persona Física</option>";
    echo "<option value='moral'>Persona Moral</option>";
    echo "</select>";
    echo "</div>";
    
    echo "<button type='submit'>Crear nuevo requisito</button>";
    echo "</form>";
    
    exit();
}

// Mostrar los datos del requisito
echo "<h2>Detalles del requisito</h2>";
echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
echo "<tr><th>ID</th><td>{$requisito->id}</td></tr>";
echo "<tr><th>Categoría ID</th><td>{$requisito->categoria_id}</td></tr>";
echo "<tr><th>Documento ID</th><td>{$requisito->documento_id}</td></tr>";
echo "<tr><th>Es obligatorio</th><td>" . ($requisito->es_obligatorio ? 'Sí' : 'No') . "</td></tr>";
echo "<tr><th>Aplica a</th><td>{$requisito->aplica_a}</td></tr>";
echo "</table>";

// Verificar la relación documento
echo "<h2>Verificación de la relación documento</h2>";

try {
    // Intentar cargar la relación
    echo "<p>Intentando cargar relación documento...</p>";
    
    // Método 1: Acceder directamente (podría estar cargado por eager loading)
    echo "<h3>Método 1: Acceso directo a la propiedad</h3>";
    $tieneRelacion = isset($requisito->documento);
    echo "<p>Tiene relación cargada: " . ($tieneRelacion ? 'Sí' : 'No') . "</p>";
    
    if ($tieneRelacion) {
        echo "<p>Documento: " . $requisito->documento->nombre . " (ID: " . $requisito->documento->id . ")</p>";
    }
    
    // Método 2: Recargar la relación
    echo "<h3>Método 2: Cargar explícitamente la relación</h3>";
    $requisito->load('documento');
    
    $tieneRelacion = isset($requisito->documento);
    echo "<p>Tiene relación después de load(): " . ($tieneRelacion ? 'Sí' : 'No') . "</p>";
    
    if ($tieneRelacion) {
        echo "<p>Documento: " . $requisito->documento->nombre . " (ID: " . $requisito->documento->id . ")</p>";
    } else {
        echo "<p style='color:red'>La relación documento no pudo cargarse. El documento podría no existir.</p>";
    }
    
    // Método 3: Verificar el documento directamente
    echo "<h3>Método 3: Buscar el documento directamente</h3>";
    $documento = TipoDocumento::find($requisito->documento_id);
    
    if ($documento) {
        echo "<p>Documento encontrado: " . $documento->nombre . " (ID: " . $documento->id . ")</p>";
    } else {
        echo "<p style='color:red'>El documento con ID " . $requisito->documento_id . " no existe en la base de datos.</p>";
    }
    
} catch (\Exception $e) {
    echo "<p style='color:red'>Error al verificar la relación: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

// Mostrar el código de la definición de la relación
echo "<h2>Definición de la relación en el modelo</h2>";
echo "<pre>
public function documento()
{
    return \$this->belongsTo(TipoDocumento::class, 'documento_id');
}
</pre>";

// Verificar todos los requisitos para detectar problemas
echo "<h2>Verificación de todos los requisitos</h2>";

try {
    $allReqs = CategoriaDocumentoRequisito::with('documento')->get();
    $total = $allReqs->count();
    $conProblemas = 0;
    
    echo "<p>Total de requisitos: $total</p>";
    
    echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
    echo "<tr><th>ID</th><th>Categoría ID</th><th>Documento ID</th><th>Tiene Documento</th><th>Nombre Documento</th></tr>";
    
    foreach ($allReqs as $req) {
        $tieneDocumento = isset($req->documento);
        if (!$tieneDocumento) {
            $conProblemas++;
        }
        
        $estilo = $tieneDocumento ? '' : 'background-color:#ffe0e0';
        
        echo "<tr style='$estilo'>";
        echo "<td>{$req->id}</td>";
        echo "<td>{$req->categoria_id}</td>";
        echo "<td>{$req->documento_id}</td>";
        echo "<td>" . ($tieneDocumento ? 'Sí' : 'No') . "</td>";
        echo "<td>" . ($tieneDocumento ? $req->documento->nombre : 'No disponible') . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    if ($conProblemas > 0) {
        echo "<p style='color:red'>Se encontraron $conProblemas requisitos con problemas de relación.</p>";
    } else {
        echo "<p style='color:green'>Todos los requisitos tienen su relación documento correctamente cargada.</p>";
    }
    
} catch (\Exception $e) {
    echo "<p style='color:red'>Error al verificar todos los requisitos: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

// Mostrar consulta SQL para diagnóstico
echo "<h2>Consulta SQL para diagnóstico</h2>";

try {
    $categoriaId = $requisito->categoria_id;
    $tipoPersona = 'ambos'; // Modificar según sea necesario
    
    $query = CategoriaDocumentoRequisito::where('categoria_id', $categoriaId);
    
    if ($tipoPersona == 'fisica') {
        $query->where(function($q) {
            $q->where('aplica_a', 'fisica')
              ->orWhere('aplica_a', 'ambos')
              ->orWhereNull('aplica_a');
        });
    } else if ($tipoPersona == 'moral') {
        $query->where(function($q) {
            $q->where('aplica_a', 'moral')
              ->orWhere('aplica_a', 'ambos')
              ->orWhereNull('aplica_a');
        });
    }
    
    $query->with('documento');
    
    $sql = $query->toSql();
    $bindings = $query->getBindings();
    
    echo "<h3>SQL Query:</h3>";
    echo "<pre>$sql</pre>";
    
    echo "<h3>Bindings:</h3>";
    echo "<pre>";
    print_r($bindings);
    echo "</pre>";
    
    $result = $query->get();
    
    echo "<h3>Resultados:</h3>";
    echo "<p>Total: " . $result->count() . " registros</p>";
    
} catch (\Exception $e) {
    echo "<p style='color:red'>Error al ejecutar consulta de diagnóstico: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "<p><a href='test-diagnostico-completo.php'>Ejecutar diagnóstico completo</a></p>";
