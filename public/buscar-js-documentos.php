<?php
/**
 * Script para depurar el JavaScript relacionado con la carga de documentos
 */

// Inicializar Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Ubicaciones comunes de los archivos JS
$jsLocations = [
    'public/js',
    'resources/js',
    'resources/assets/js',
    'public/assets/js',
];

// Patrones de búsqueda
$searchPatterns = [
    'categoria', 
    'documentos', 
    'ajax',
    'cargarDocumentos',
    'tipo_persona',
    'categoria_id'
];

echo "<!DOCTYPE html>
<html>
<head>
    <title>Depuración de JavaScript</title>
    <meta charset=\"utf-8\">
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; line-height: 1.6; }
        h1, h2 { color: #333; }
        pre { background: #f5f5f5; padding: 10px; border: 1px solid #ddd; overflow: auto; }
        .highlight { background-color: #ffff99; }
        .file-path { color: #888; font-size: 0.9em; margin-bottom: 5px; }
    </style>
</head>
<body>";

echo "<h1>Depuración de JavaScript para Carga de Documentos</h1>";
echo "<p>Este script busca en los archivos JavaScript código relacionado con la carga de documentos por categoría.</p>";

// Función para buscar en archivos
function buscarEnArchivos($dir, $patterns) {
    $results = [];
    
    if (!is_dir($dir)) {
        return $results;
    }
    
    $files = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
    );
    
    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === 'js') {
            $content = file_get_contents($file->getPathname());
            $matches = [];
            
            foreach ($patterns as $pattern) {
                if (stripos($content, $pattern) !== false) {
                    // Si encuentra alguna coincidencia, agregar el archivo a los resultados
                    $results[$file->getPathname()] = $content;
                    break;
                }
            }
        }
    }
    
    return $results;
}

// Buscar en las ubicaciones especificadas
$allResults = [];

foreach ($jsLocations as $location) {
    $dir = __DIR__ . '/../' . $location;
    $results = buscarEnArchivos($dir, $searchPatterns);
    $allResults = array_merge($allResults, $results);
}

// Mostrar resultados
if (empty($allResults)) {
    echo "<p>No se encontraron archivos JavaScript que coincidan con los patrones de búsqueda.</p>";
    echo "<p>Ubicaciones buscadas:</p><ul>";
    foreach ($jsLocations as $location) {
        $dir = __DIR__ . '/../' . $location;
        echo "<li>" . htmlspecialchars($dir) . (is_dir($dir) ? " (existe)" : " (no existe)") . "</li>";
    }
    echo "</ul>";
    
    // Buscar en vistas Blade
    echo "<h2>Buscando en archivos Blade</h2>";
    $bladeDir = __DIR__ . '/../resources/views';
    
    if (is_dir($bladeDir)) {
        $bladeFiles = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($bladeDir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        $foundBladeScripts = [];
        
        foreach ($bladeFiles as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $content = file_get_contents($file->getPathname());
                $containsScript = false;
                
                foreach ($searchPatterns as $pattern) {
                    if (stripos($content, $pattern) !== false) {
                        $containsScript = true;
                        break;
                    }
                }
                
                if ($containsScript) {
                    $foundBladeScripts[$file->getPathname()] = $content;
                }
            }
        }
        
        if (!empty($foundBladeScripts)) {
            echo "<p>Se encontraron " . count($foundBladeScripts) . " archivos Blade con scripts relevantes:</p>";
            
            foreach ($foundBladeScripts as $path => $content) {
                $relativePath = str_replace(__DIR__ . '/../', '', $path);
                echo "<h3 class='file-path'>" . htmlspecialchars($relativePath) . "</h3>";
                
                // Extraer las secciones <script> del archivo
                preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $content, $scriptMatches);
                
                if (!empty($scriptMatches[0])) {
                    echo "<p>Scripts encontrados en este archivo:</p>";
                    foreach ($scriptMatches[0] as $index => $scriptTag) {
                        $scriptContent = $scriptMatches[1][$index];
                        $highlightedScript = $scriptContent;
                        
                        // Resaltar los patrones de búsqueda
                        foreach ($searchPatterns as $pattern) {
                            $highlightedScript = preg_replace('/(' . preg_quote($pattern, '/') . ')/i', '<span class="highlight">$1</span>', $highlightedScript);
                        }
                        
                        echo "<pre>" . htmlspecialchars_decode(htmlspecialchars($highlightedScript)) . "</pre>";
                    }
                } else {
                    echo "<p>No se encontraron tags &lt;script&gt; en este archivo, pero contiene algunos patrones de búsqueda.</p>";
                }
            }
        } else {
            echo "<p>No se encontraron archivos Blade con scripts relevantes.</p>";
        }
    } else {
        echo "<p>El directorio de vistas Blade no existe: " . htmlspecialchars($bladeDir) . "</p>";
    }
    
    // Proporcionar un ejemplo de código correcto
    echo "<h2>Ejemplo de Código JavaScript Correcto</h2>";
    echo "<p>A continuación se muestra un ejemplo de código JavaScript que debería funcionar correctamente para cargar documentos por categoría:</p>";
    
    $exampleCode = <<<'CODE'
/**
 * Función para cargar documentos según la categoría seleccionada
 */
function cargarDocumentosPorCategoria() {
    const categoriaId = $('#categoria_id').val();
    const tipoPersona = $('#tipo_persona').val() || 'ambos';
    
    if (!categoriaId) {
        console.warn('No se ha seleccionado ninguna categoría');
        return;
    }
    
    // Mostrar indicador de carga
    $('#documentos_container').html('<p>Cargando documentos...</p>');
    
    // Realizar la petición AJAX
    $.ajax({
        url: '/api/documentos-por-categoria',
        method: 'GET',
        data: {
            categoria_id: categoriaId,
            tipo_persona: tipoPersona
        },
        success: function(response) {
            console.log('Documentos cargados:', response);
            
            if (response && response.length > 0) {
                let html = '<table class="table">';
                html += '<thead><tr><th>Documento</th><th>Obligatorio</th><th>Acciones</th></tr></thead>';
                html += '<tbody>';
                
                response.forEach(function(doc) {
                    html += '<tr>';
                    html += '<td>' + doc.nombre + '</td>';
                    html += '<td>' + (doc.es_obligatorio ? 'Sí' : 'No') + '</td>';
                    html += '<td><button class="btn btn-sm btn-primary">Subir</button></td>';
                    html += '</tr>';
                });
                
                html += '</tbody></table>';
                $('#documentos_container').html(html);
            } else {
                $('#documentos_container').html('<p>No hay documentos requeridos para esta categoría</p>');
            }
        },
        error: function(xhr) {
            console.error('Error al cargar documentos:', xhr.responseText);
            $('#documentos_container').html('<p class="text-danger">Error al cargar documentos</p>');
        }
    });
}

// Asociar evento change al select de categoría
$(document).ready(function() {
    $('#categoria_id').change(cargarDocumentosPorCategoria);
    
    // Cargar documentos si ya hay una categoría seleccionada al cargar la página
    if ($('#categoria_id').val()) {
        cargarDocumentosPorCategoria();
    }
});
CODE;
    
    echo "<pre>" . htmlspecialchars($exampleCode) . "</pre>";
} else {
    echo "<p>Se encontraron " . count($allResults) . " archivos JavaScript relevantes:</p>";
    
    foreach ($allResults as $path => $content) {
        $relativePath = str_replace(__DIR__ . '/../', '', $path);
        echo "<h3 class='file-path'>" . htmlspecialchars($relativePath) . "</h3>";
        
        // Resaltar los patrones de búsqueda
        $highlightedContent = $content;
        foreach ($searchPatterns as $pattern) {
            $highlightedContent = preg_replace('/(' . preg_quote($pattern, '/') . ')/i', '<span class="highlight">$1</span>', $highlightedContent);
        }
        
        echo "<pre>" . htmlspecialchars_decode(htmlspecialchars($highlightedContent)) . "</pre>";
    }
}

echo "</body>
</html>";
