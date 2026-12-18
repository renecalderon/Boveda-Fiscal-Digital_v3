# Declaraciones SAT

## Arquitectura e integración

El módulo usa la autenticación y los permisos Spatie existentes. MySQL conserva usuarios, sucursales y empresas; el acceso se deriva de `User → sucursal_user → Sucursal → Empresa`. Las declaraciones, documentos, importaciones e historial se almacenan en MongoDB y todas las consultas se limitan por `empresa_id`.

Los PDF originales y textos derivados usan el disco configurado, normalmente S3. Los importes se conservan como cadenas decimales exactas. La presentación o existencia de una línea de captura no se considera evidencia de pago.

## Instalación

Requisitos del entorno:

- PHP y extensiones compatibles con el proyecto, incluida `mongodb`.
- MongoDB y MySQL configurados.
- Poppler: `pdftotext`, `pdfinfo` y `pdftoppm`.
- Tesseract con idioma español (`spa`) para PDF escaneados.
- Bucket S3 o disco Laravel configurado con almacenamiento privado.

No se agregaron paquetes Composer para este módulo. Se reutilizan Smalot PDF Parser, Symfony Process, DomPDF y Maatwebsite Excel.

```bash
php artisan declaraciones:indices
php artisan db:seed --class=DeclaracionesSatPermissionSeeder
php artisan config:clear
```

Asignar permisos a los roles correspondientes. `Sysadmin` recibe los permisos al ejecutar el seeder.

Variables principales:

```dotenv
DECLARACIONES_STORAGE_DISK=s3
DECLARACIONES_MAX_PDF_KB=20480
DECLARACIONES_QUEUE_CONNECTION=database
DECLARACIONES_QUEUE=declaraciones
DECLARACIONES_PDFTOTEXT_BINARY=pdftotext
DECLARACIONES_OCR_ENABLED=true
DECLARACIONES_OCR_LANGUAGE=spa
DECLARACIONES_OCR_DPI=300
DECLARACIONES_OCR_TIMEOUT=300
```

Si Tesseract no tiene `spa`, el OCR se detiene con un error explícito; no cambia silenciosamente a otro idioma.

## Colas

La carga y el importador registran el documento y despachan dos Jobs: texto/OCR y extracción fiscal. La conexión predeterminada del módulo es `database`, de modo que el scheduler no espera el OCR.

```bash
php artisan queue:work database --queue=declaraciones --sleep=3 --tries=1 --timeout=480
```

En producción, configurar este worker como servicio supervisado. La cola y el timeout deben coincidir con la configuración.

## Importación automática

La importación está desactivada por omisión. Configurar un arreglo JSON en una sola línea:

```dotenv
DECLARACIONES_IMPORTACION_ENABLED=true
DECLARACIONES_IMPORTACION_SCHEDULE="*/15 * * * *"
DECLARACIONES_IMPORTACION_ORIGENES='[{"nombre":"SAT fiscal","directorio":"/data/declaraciones","rfc":"XAXX010101000","habilitado":true,"mover_procesados":false,"procesados":"/data/declaraciones-procesadas","mover_errores":false,"errores":"/data/declaraciones-errores"}]'
```

Campos de cada origen:

- `nombre`: identificador único para historial y para `--origen`.
- `directorio`: entrada; la búsqueda es recursiva.
- `empresa_id` o `rfc`: asociación opcional. Si se omiten, se busca el RFC extraído en las empresas registradas.
- `ejercicio` y `periodo`: valores opcionales solo para orígenes que realmente correspondan a ese periodo.
- `habilitado`: activa o desactiva el origen.
- `mover_procesados` y `procesados`: movimiento opcional después de registrar y encolar.
- `mover_errores` y `errores`: movimiento opcional de rechazados.

No se exige una estructura de carpetas. Se admite, por ejemplo:

```text
/data/declaraciones/XAXX010101000/2026/01/declaracion.pdf
/data/declaraciones/XAXX010101000/2026/01/acuse.pdf
/data/declaraciones/2026-02/documento.pdf
```

El RFC, ejercicio y periodo se identifican por contenido, ruta o configuración. Si no son confiables, el archivo se rechaza y el error queda en `declaraciones_importaciones`. SHA-256 evita duplicados en ejecuciones repetidas. Nunca se sobrescriben destinos.

Ejecución manual:

```bash
php artisan declaraciones:importar
php artisan declaraciones:importar --origen="SAT fiscal"
```

## Scheduler

El servidor debe ejecutar `schedule:run` cada minuto:

```cron
* * * * * cd /ruta/boveda-fiscal-digital && php artisan schedule:run >> /dev/null 2>&1
```

Comprobación:

```bash
DECLARACIONES_IMPORTACION_ENABLED=true php artisan schedule:list
```

## Extracción y revisión

1. Poppler extrae texto nativo con diseño por páginas.
2. Smalot es el respaldo si Poppler falla.
3. OCR se ejecuta solo cuando el texto es insuficiente y está habilitado.
4. Se clasifican declaración, acuses, línea de captura, formato y comprobante.
5. Se guardan RFC, ejercicio, periodo, presentación, número de operación, fechas, conceptos, valor original/normalizado, página, evidencia, motor y confianza disponible.
6. Las discrepancias marcan revisión; no reasignan automáticamente la empresa.
7. Cada reprocesamiento crea un texto derivado nuevo y conserva el PDF e historial.

El usuario con permiso de corrección puede modificar un concepto indicando el motivo. El valor original y el anterior permanecen en el historial. La validación manual requiere otro permiso y no se permite con documentos pendientes, en proceso o con error.

Comandos de operación:

```bash
php artisan declaraciones:reprocesar DOCUMENTO_ID
php artisan declaraciones:reprocesar --errores
php artisan declaraciones:pendientes
php artisan declaraciones:integridad
php artisan declaraciones:integridad --sha256
```

## Formatos soportados inicialmente

Se validó texto nativo de declaraciones provisionales/definitivas federales de ISR para personas morales, normales y complementarias, con sus acuses de recibo. El extractor incluye ingresos, coeficiente, utilidad, base, ISR causado, pagos anteriores, retenciones, importes a cargo/pagar y conceptos adicionales con evidencia.

Existen reglas iniciales para IVA y retenciones: bases gravadas, IVA trasladado/acreditable/retenido, saldos a favor, importes retenidos y totales. Los formatos desconocidos se conservan como documentos y conceptos adicionales cuando pueden identificarse; los campos ausentes permanecen ausentes, no se sustituyen por cero.

Ejemplos ficticios de nombres aceptados:

```text
XAXX010101000.38.2026.123456789012.pdf
Acuse.XAXX010101000.38.2026.123456789012.pdf
```

El contenido, no el nombre, determina la clasificación.

## Análisis y seguridad

Dashboard, análisis por empresa, comparativos y consulta histórica usan los mismos filtros de empresas autorizadas. Las alertas por periodos ausentes indican “documentación no localizada”; no afirman incumplimiento. Los resultados enlazan a las declaraciones y documentos originales.

La matriz documental (`/declaraciones-sat/matriz`) presenta empresas autorizadas contra los doce periodos de un ejercicio. Sus estados son `OK` (declaración y acuse procesados), `Complementaria`, `Procesando`, `Revisar` (error, revisión pendiente o falta de acuse) y `Sin archivo` (sin declaración registrada). Cada celda con evidencia enlaza al expediente; “Sin archivo” describe únicamente la documentación conocida y no determina cumplimiento fiscal.

Las descargas y el visor verifican policy, empresa y pertenencia del documento a la declaración de la URL. La exportación requiere `declaraciones-sat-exportar` y aplica los filtros multiempresa del listado.

## Verificación

```bash
php artisan test
php artisan route:list --name=declaraciones-sat
php artisan view:cache
```

Las carpetas locales `declaracion/` y `declaraciones/` están excluidas de Git para evitar versionar documentación fiscal real.
