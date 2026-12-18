<?php

/*
|--------------------------------------------------------------------------
| Origen del ISAN de la determinación de impuestos
|--------------------------------------------------------------------------
|
| Define de dónde sale el ISAN de las facturas de vehículo del tab "Ingresos
| para ISR" y, con él, la clasificación Nuevos / Seminuevos:
|
|   - 'tarifa' : se calcula con la tarifa del ejercicio (tabla isan_tarifas)
|                a partir del subtotal y la clave vehicular del CFDI, y la
|                serie del catálogo local decide Nuevos vs Seminuevos.
|
|   - 'erp'    : se lee de la tabla CFDIUnidades del MSSQL de la agencia,
|                cruzando serie+folio del CFDI contra la columna SerieFolio.
|                La columna ISAN da el importe y la columna Tipo decide si el
|                documento va a "Factura PUE/PPD" (Nuevos) o a "Factura
|                Seminuevos PUE/PPD". Los CFDI sin cruce en el ERP caen de
|                regreso al cálculo por tarifa.
|
| La conexión MSSQL es la de la agencia, "{RFC}_sqlsrv" de config/database.php
| (variables {RFC}_DB_HOST / _PORT / _DATABASE / _USERNAME / _PASSWORD).
|
*/

return [
    'fuente' => strtolower((string) env('ISAN_FUENTE', 'tarifa')), // tarifa | erp

    // Tabla del MSSQL de la agencia con un renglón por CFDI de unidad.
    'tabla' => (string) env('ISAN_ERP_TABLA', 'CFDIUnidades'),

    // Segundos de espera al conectar/consultar el ERP. Si la agencia no responde
    // se degrada al cálculo por tarifa en vez de colgar el cálculo.
    'timeout' => (int) env('ISAN_ERP_TIMEOUT', 10),
];
