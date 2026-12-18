<?php

return [
    'storage_disk' => env('DECLARACIONES_STORAGE_DISK', 's3'),
    'storage_prefix' => 'DeclaracionesSAT',
    'max_pdf_kb' => (int) env('DECLARACIONES_MAX_PDF_KB', 20480),
    'allowed_extensions' => ['pdf'],
    'queue' => env('DECLARACIONES_QUEUE', 'declaraciones'),
    'queue_connection' => env('DECLARACIONES_QUEUE_CONNECTION', 'database'),

    'extraccion' => [
        'pdftotext_binary' => env('DECLARACIONES_PDFTOTEXT_BINARY', 'pdftotext'),
        'timeout' => (int) env('DECLARACIONES_EXTRACCION_TIMEOUT', 120),
        'minimo_caracteres' => (int) env('DECLARACIONES_MINIMO_CARACTERES', 80),
        'confianza_revision' => (float) env('DECLARACIONES_CONFIANZA_REVISION', 75),
    ],

    'ocr' => [
        'enabled' => env('DECLARACIONES_OCR_ENABLED', true),
        'pdftoppm_binary' => env('DECLARACIONES_PDFTOPPM_BINARY', 'pdftoppm'),
        'tesseract_binary' => env('DECLARACIONES_TESSERACT_BINARY', 'tesseract'),
        'language' => env('DECLARACIONES_OCR_LANGUAGE', 'spa'),
        'dpi' => (int) env('DECLARACIONES_OCR_DPI', 300),
        'timeout' => (int) env('DECLARACIONES_OCR_TIMEOUT', 300),
    ],

    'importacion' => [
        'enabled' => env('DECLARACIONES_IMPORTACION_ENABLED', false),
        'schedule' => env('DECLARACIONES_IMPORTACION_SCHEDULE', '*/15 * * * *'),
        'origenes' => json_decode(env('DECLARACIONES_IMPORTACION_ORIGENES', '[]'), true) ?: [],
        'lock_seconds' => (int) env('DECLARACIONES_IMPORTACION_LOCK_SECONDS', 3600),
    ],

    'tipos_declaracion' => [
        'pagos_provisionales_isr' => 'Pagos provisionales de ISR',
        'iva' => 'IVA mensual',
        'retenciones' => 'Retenciones',
        'otros_impuestos' => 'Otros impuestos federales',
        'por_clasificar' => 'Por clasificar',
    ],

    'tipos_presentacion' => [
        'normal' => 'Normal',
        'complementaria' => 'Complementaria',
        'por_identificar' => 'Por identificar',
    ],

    'tipos_documento' => [
        'declaracion' => 'Declaración',
        'acuse_recibo' => 'Acuse de recibo',
        'acuse_presentacion' => 'Acuse de presentación',
        'linea_captura' => 'Línea de captura',
        'formato_pago' => 'Formato para pago de contribuciones federales',
        'comprobante_pago' => 'Comprobante de pago',
        'otro' => 'Otro documento relacionado',
    ],
];
