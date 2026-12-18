# Módulo: Cancelaciones CFDI

Administra las cancelaciones de CFDI emitidos por las empresas asignadas al usuario. Las solicitudes emitidas se firman con el certificado recuperado de Bóveda y se envían directamente al SAT, sin pasar por un PAC. La consulta y respuesta de solicitudes recibidas utiliza el PAC configurado y se documenta por separado en `docs/modulo-cancelaciones-recibidas.md`.

## Componentes principales

- `SolicitarCancelacion`: búsqueda, validación, resumen y confirmación individual.
- `CancelacionMasiva`: selección múltiple y un Job independiente por CFDI.
- `ValidadorCancelacionCfdi`: validaciones locales y evaluación orientativa de aceptación.
- `SolicitudCancelacionService`: ejecución idempotente, respuesta SAT e historial.
- `BandejaCancelaciones` y el expediente de solicitud: seguimiento, auditoría y acuses.
- `config/cancelaciones.php`: reglas, límites de lotes, almacenamiento y programación.

Todas las operaciones comprueban permisos y acceso a la empresa mediante las relaciones existentes de usuarios y sucursales. Los Jobs vuelven a comprobar el permiso antes de ejecutar la operación.

## Evaluación previa de aceptación

Al pulsar **Revisar solicitud** o **Revisar lote**, el sistema presenta una de estas clasificaciones:

- `sin_aceptacion`: el estatus consultado en el SAT o una excepción configurable indica que no se requiere aceptación del receptor.
- `con_aceptacion`: el SAT reporta expresamente el CFDI como cancelable con aceptación.
- `por_determinar`: los datos almacenados no bastan para clasificar la solicitud. No se interpreta como una exención ni como un rechazo.

El estatus devuelto por el SAT tiene prioridad sobre las excepciones calculadas localmente. La clasificación es orientativa y no sustituye el criterio del contador ni la respuesta del servicio de cancelación.

Las excepciones implementadas son:

1. Tipos de comprobante `N`, `E`, `T` y `P`.
2. Receptor con RFC genérico de público en general `XAXX010101000`.
3. Receptor con RFC genérico de residente en el extranjero `XEXX010101000`.
4. Total menor o igual al límite configurado, únicamente cuando la moneda es `MXN`.
5. Solicitud preparada dentro del plazo posterior a la emisión configurado, de forma predeterminada 24 horas.

Una fecha ausente o inválida nunca se interpreta como emisión reciente. No se convierten importes de otras monedas ni se les aplica el límite en pesos. Otros supuestos fiscales que requieran información no disponible permanecen como `por_determinar`.

### CFDI relacionados

- Con motivo `01`, se exige un CFDI sustituto distinto, existente y con el mismo emisor, receptor y tipo; se muestra una advertencia para conservar la evidencia del vínculo.
- Con motivos `02`, `03` o `04`, los relacionados bloquean la revisión cuando el SAT no reporta el CFDI como cancelable.
- Si el SAT sí lo reporta como cancelable, se permite continuar y se muestra la advertencia correspondiente.

La existencia de relacionados no se traduce automáticamente en una regla fiscal definitiva fuera de estos casos. El SAT conserva la decisión final.

### Consulta de estados de relacionados

En la solicitud individual, **Consultar estados** busca cada UUID declarado en el XML dentro de `EmitidasSAT` y `RecibidasSAT` de la empresa seleccionada. Si localiza el comprobante, utiliza el servicio público de consulta de estado del SAT; si no hay respuesta, conserva y distingue el estado almacenado. Un UUID sin comprobante local queda como **No localizado en Bóveda** y no genera una consulta incompleta al SAT.

Esta acción no modifica estados, no envía cancelaciones y no descubre relaciones adicionales. La [documentación oficial del servicio de consulta de CFDI relacionados](https://www.sat.gob.mx/minisitio/Factura/documentos/cancelacion/consulta_cfdi_relacionados.pdf) restringe ese servicio a PAC mediante autenticación. Por ello no se presenta como una consulta directa disponible con el CSD de la empresa ni se agregó un PAC al flujo de emitidas. Para obtener la red oficial completa de relacionados se requiere contratar y autorizar un canal compatible, sin simular su respuesta.

## Configuración de reglas

Valores predeterminados en `.env.example`:

```dotenv
CANCELACIONES_MONTO_SIN_ACEPTACION=1000.00
CANCELACIONES_HORAS_SIN_ACEPTACION=24
```

El límite se expresa como decimal sin separadores de miles. El plazo se expresa en horas. Los tipos y RFC genéricos se mantienen en `config/cancelaciones.php` dentro de `reglas`.

Fuente de las reglas configuradas: [Preguntas frecuentes y escenarios de cancelación del SAT, versión 25 de agosto de 2026](https://www.sat.gob.mx/minisitio/Factura/documentos/PreguntasFrecuentes_CancelacionFactura25082026.pdf). Para relacionados y el tratamiento del motivo 01 se consultó la [Guía del servicio de cancelación](https://www.sat.gob.mx/minisitio/Factura/documentos/cancelacion/ar_servicio_cancelacion.pdf).

Al cambiar disposiciones, actualiza `reglas.version`, `reglas.fuente` y los valores aplicables. No conviertas una regla en una excepción automática si el CFDI no contiene los datos necesarios para demostrarla.

## Confirmación y estados

Buscar o revisar un CFDI no genera una cancelación. El envío individual requiere confirmación explícita; el lote requiere revisar su resumen antes de encolar los Jobs. La idempotencia evita duplicar una operación por doble clic o reintentos controlados.

Una solicitud enviada, encolada, aceptada para proceso o pendiente de aceptación **no equivale a un CFDI cancelado**. Sólo una respuesta confirmatoria del SAT actualiza ese estado. Los errores de comunicación permanecen como tales y no se transforman en cancelaciones.

## Puesta en marcha

```bash
php artisan migrate
php artisan db:seed --class=Database\\Seeders\\CancelacionesCfdiPermissionSeeder
php artisan cancelaciones:indices
php artisan queue:work --queue=sat
```

La consulta programada está desactivada de forma predeterminada. Para habilitarla se utilizan `CANCELACIONES_CONSULTA_ENABLED`, `CANCELACIONES_CONSULTA_SCHEDULE`, `CANCELACIONES_CONSULTA_LIMITE` y `CANCELACIONES_MINUTOS_REINTENTO`. Los acuses se conservan como evidencia privada con validación de integridad y sin sobrescribir comprobantes anteriores.

## Alertas de seguimiento desactualizado

`SeguimientoCancelacionService` identifica solicitudes emitidas en estado `enviada`, `en_proceso` o `resultado_desconocido` cuya última consulta alcanzó el umbral configurado. Si nunca se han consultado, utiliza la fecha de solicitud. Las solicitudes canceladas, rechazadas o con plazo vencido quedan excluidas; si no existe ninguna fecha de referencia no se inventa una antigüedad.

La bandeja permite filtrar **Sólo desactualizadas** y muestra una etiqueta con el umbral. Esta señal no modifica el estado de la solicitud, el estado del CFDI ni el estado de comunicación.

El diagnóstico manual se ejecuta con:

```bash
php artisan cancelaciones:detectar-desactualizadas --limite=100
php artisan cancelaciones:detectar-desactualizadas --rfc=AAA010101AA1
```

El comando sólo lista las coincidencias; no consulta el SAT ni reenvía cancelaciones. Su ejecución programada está desactivada por defecto y se controla con:

```dotenv
CANCELACIONES_HORAS_ALERTA=24
CANCELACIONES_ALERTA_ENABLED=false
CANCELACIONES_ALERTA_SCHEDULE="17 * * * *"
CANCELACIONES_ALERTA_LIMITE=100
```

Al activarla, el resultado se agrega a `storage/logs/cancelaciones-seguimiento.log`. Ejecuta `php artisan cancelaciones:indices` para crear el índice de seguimiento por última consulta y fecha de solicitud.

## Pruebas

Las pruebas unitarias y de Livewire usan mocks y no realizan cancelaciones reales ni llamadas SAT/PAC. Comprueban la evaluación de aceptación, relacionados, confirmación, idempotencia, aislamiento multiempresa y ausencia de envíos durante la revisión.
