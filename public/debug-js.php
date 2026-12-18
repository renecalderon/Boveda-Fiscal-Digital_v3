<?php
/**
 * Script para depurar el JavaScript relacionado con la carga de documentos
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../bootstrap/app.php';

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;

// Inicializar la aplicación
$app = app();
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Encabezado HTML
echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Depuración de Errores JavaScript</title>
    <link rel='stylesheet' href='https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css'>
    <style>
        body { padding: 20px; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 5px; overflow: auto; }
        .js-error { background-color: #ffe6e6; border: 1px solid #ff8080; padding: 5px; }
        .line { display: block; }
        .line-number { display: inline-block; width: 40px; user-select: none; color: #999; }
        .highlight { background-color: yellow; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>Depuración de Errores JavaScript</h1>";

// Renderizar la vista de proveedores
try {
    // Simulamos los datos que enviaría el controlador
    $proveedores = \App\Models\Proveedor::paginate(15);
    
    // Renderizar la vista
    $html = view('proveedores.index', compact('proveedores'))->render();
    
    // Buscar todas las etiquetas script en el HTML
    preg_match_all('/<script\b[^>]*>(.*?)<\/script>/si', $html, $matches, PREG_SET_ORDER);
    
    echo "<div class='card mb-4'>
        <div class='card-header'>Análisis de bloques JavaScript</div>
        <div class='card-body'>";
    
    if (count($matches) > 0) {
        echo "<p>Se encontraron " . count($matches) . " bloques de script:</p>";
        
        foreach ($matches as $index => $match) {
            $scriptContent = $match[1];
            $lineNumber = 1;
            
            // Limpiar el contenido para mostrarlo
            $safeContent = htmlspecialchars($scriptContent);
            
            // Añadir números de línea
            $lines = explode("\n", $safeContent);
            $numberedLines = "";
            foreach ($lines as $i => $line) {
                $lineNum = $lineNumber + $i;
                $numberedLines .= '<span class="line"><span class="line-number">' . $lineNum . '</span>' . $line . '</span>';
            }
            
            echo "<div class='card mb-3'>
                <div class='card-header'>Script #" . ($index + 1) . "</div>
                <div class='card-body'>
                    <pre>" . $numberedLines . "</pre>
                </div>
            </div>";
        }
    } else {
        echo "<p>No se encontraron bloques de script en la vista.</p>";
    }
    
    echo "</div>
    </div>";
    
    // Analizar el HTML completo línea por línea
    echo "<div class='card'>
        <div class='card-header'>Análisis del HTML Completo</div>
        <div class='card-body'>";
    
    $lines = explode("\n", $html);
    echo "<p>El HTML tiene " . count($lines) . " líneas. Mostrando líneas sospechosas:</p>";
    
    // Patrones de errores comunes
    $errorPatterns = [
        '/\{\{.*?\\\'.*?\}\}/', // Comillas simples mal escapadas en expresiones Blade
        '/\{\{.*?".*?\}\}/',    // Comillas dobles mal escapadas en expresiones Blade
        '/<script.*?>[^<]*?[^\x00-\x7F][^<]*?<\/script>/' // Caracteres no ASCII en scripts
    ];
    
    $suspiciousLines = [];
    
    foreach ($lines as $i => $line) {
        $lineNumber = $i + 1;
        $suspicious = false;
        
        // Buscar patrones sospechosos
        foreach ($errorPatterns as $pattern) {
            if (preg_match($pattern, $line)) {
                $suspicious = true;
                break;
            }
        }
        
        // Verificar caracteres especiales
        if (strpos($line, ''') !== false || strpos($line, ''') !== false || 
            strpos($line, '"') !== false || strpos($line, '"') !== false) {
            $suspicious = true;
        }
        
        // Si la línea está cerca de la 305
        if ($lineNumber >= 300 && $lineNumber <= 310) {
            $suspicious = true;
        }
        
        if ($suspicious) {
            $suspiciousLines[] = [
                'number' => $lineNumber,
                'content' => $line
            ];
        }
    }
    
    if (count($suspiciousLines) > 0) {
        echo "<div class='table-responsive'>
            <table class='table table-sm'>
                <thead>
                    <tr>
                        <th>Línea</th>
                        <th>Contenido</th>
                    </tr>
                </thead>
                <tbody>";
        
        foreach ($suspiciousLines as $line) {
            $highlight = ($line['number'] >= 304 && $line['number'] <= 306) ? 'highlight' : '';
            echo "<tr class='{$highlight}'>
                <td>" . $line['number'] . "</td>
                <td><code>" . htmlspecialchars($line['content']) . "</code></td>
            </tr>";
        }
        
        echo "</tbody>
            </table>
        </div>";
    } else {
        echo "<p>No se encontraron líneas sospechosas.</p>";
    }
    
    echo "</div>
    </div>";
    
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>
        <h3>Error al renderizar la vista</h3>
        <p><strong>Mensaje:</strong> " . htmlspecialchars($e->getMessage()) . "</p>
        <p><strong>Archivo:</strong> " . htmlspecialchars($e->getFile()) . "</p>
        <p><strong>Línea:</strong> " . $e->getLine() . "</p>
        <h5>Stack trace:</h5>
        <pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>
    </div>";
}

echo "</div>
</body>
</html>";
