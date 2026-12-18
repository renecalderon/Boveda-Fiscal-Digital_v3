<?php
// Este es un archivo PHP simple que no usa el framework Laravel
// Puede ser útil para probar si hay un problema con la configuración de Laravel

// Obtener parámetros de la solicitud
$categoria_id = $_GET['categoria_id'] ?? 'no proporcionado';
$proveedor_id = $_GET['proveedor_id'] ?? 'no proporcionado';

// Establecer el tipo de contenido explícitamente
header('Content-Type: text/html; charset=UTF-8');

// Registrar la solicitud en un archivo de log para diagnóstico
$logData = date('Y-m-d H:i:s') . " - Solicitud recibida: categoria=$categoria_id, proveedor=$proveedor_id\n";
file_put_contents(__DIR__ . '/test-docs-log.txt', $logData, FILE_APPEND);

// Devolver una respuesta HTML simple
echo <<<HTML
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Documentos de Prueba (PHP Directo)</h3>
    </div>
    <div class="card-body">
        <div class="alert alert-success">
            <p><strong>Solicitud procesada correctamente!</strong></p>
            <p>Esta respuesta fue generada por un archivo PHP directo (fuera de Laravel).</p>
            <p>Categoría: {$categoria_id}</p>
            <p>Proveedor: {$proveedor_id}</p>
            <p>Hora: " . date('Y-m-d H:i:s') . "</p>
        </div>
        
        <ul class="list-group">
            <li class="list-group-item">Documento PHP directo 1 <span class="badge badge-primary">Obligatorio</span></li>
            <li class="list-group-item">Documento PHP directo 2 <span class="badge badge-secondary">Opcional</span></li>
            <li class="list-group-item">Documento PHP directo 3 <span class="badge badge-primary">Obligatorio</span></li>
        </ul>
    </div>
</div>
HTML;
