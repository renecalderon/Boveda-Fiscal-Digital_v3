# Módulo: Cancelaciones Recibidas (Edicom)

Permite, como **receptor**, consultar las solicitudes de cancelación que los
proveedores (emisores) piden sobre CFDI que nos emitieron, y **aceptarlas o
rechazarlas** a través del PAC **Edicom**. El SAT da 72 h para responder; sin
respuesta, la cancelación se considera **aceptada**.

## Arquitectura

| Capa | Archivo | Rol |
|------|---------|-----|
| Config | `config/edicom.php` | URL base, endpoints, autenticación, credenciales por RFC |
| HTTP (aislada) | `app/Services/Edicom/EdicomClient.php` | **Único** punto que conoce el contrato de Edicom; devuelve estructuras normalizadas |
| Negocio | `app/Services/Edicom/EdicomCancelacionesService.php` | Sincroniza pendientes, registra decisión y acuse |
| Error | `app/Services/Edicom/EdicomException.php` | Excepción de dominio |
| Persistencia | `app/Models/CancelacionRecibida.php` + migración `..._create_cancelaciones_recibidas_table` | Bitácora MySQL; conserva también el acuse histórico como respaldo |
| Acuses | `AcuseCancelacionStorage`, `AcuseCancelacion` y `AcusesCancelacion` | XML privado en S3 con SHA-256, metadatos MongoDB e índice por recibida |
| UI | `app/Http/Livewire/Cancelaciones/CancelacionesRecibidas.php` + `resources/views/livewire/cancelaciones/recibidas.blade.php` | Pendientes, historial, aceptar/rechazar con confirmación y acceso a acuses |
| Página | `app/Http/Controllers/CancelacionesRecibidasController.php` + `resources/views/cancelaciones/recibidas.blade.php` | Rutas `cancelaciones-recibidas.index` y `cancelaciones-recibidas.acuse` |
| Scheduler y colas | `SincronizarCancelacionesRecibidas`, `SincronizarCancelacionesRecibidasJob` | Encola hasta 20 empresas por ejecución en la cola `sat`, con reintentos y bloqueo por RFC |
| Permisos | `cancelaciones-recibidas`, `cancelaciones-recibidas-aceptar`, `cancelaciones-recibidas-rechazar`, `cancelaciones-acuses-descargar` | Consulta, decisiones y descarga independientes; se validan también en el servidor |

El menú aparece bajo **Recibidas → Cancelaciones Recibidas** y también es accesible desde **Cancelaciones CFDI** para usuarios con permiso de consulta de recibidas. El permiso general `cancelaciones-recibidas` permite consultar; aceptar o rechazar requiere además su permiso específico, incluso si se manipula el estado del componente.

Cuando el PAC confirma que aplicó la respuesta, el acuse se archiva en S3 con ruta hash, visibilidad privada y metadatos MongoDB. Si el archivado falla, la respuesta aplicada no se revierte: el XML permanece en la bitácora MySQL y el historial indica que S3 está pendiente. La descarga prioriza S3, valida su SHA-256 y admite el respaldo MySQL para acuses anteriores.

## Puesta en marcha

```bash
php artisan migrate                              # crea cancelaciones_recibidas
php artisan db:seed --class=Database\\Seeders\\CancelacionesRecibidasPermissionSeeder
php artisan db:seed --class=Database\\Seeders\\CancelacionesCfdiPermissionSeeder
php artisan cancelaciones:indices                # incluye el índice de acuses por recibida
```

## Sincronización programada

La programación está desactivada por defecto con `CANCELACIONES_RECIBIDAS_ENABLED=false`. Para activarla, configura `CANCELACIONES_RECIBIDAS_ENABLED=true`, el cron `CANCELACIONES_RECIBIDAS_SCHEDULE` y el límite `CANCELACIONES_RECIBIDAS_LIMITE`. Los timeout, intentos y espera entre reintentos se controlan con `CANCELACIONES_RECIBIDAS_JOB_TIMEOUT`, `CANCELACIONES_RECIBIDAS_TRIES` y `CANCELACIONES_RECIBIDAS_BACKOFF`.

El comando `php artisan cancelaciones:sincronizar [--rfc=XXX] [--limite=20]` sólo encola empresas con credenciales PAC de consulta. Cada job consulta un RFC en la cola `sat`, evita traslapes y propaga los errores para que la cola los reintente. **Nunca acepta ni rechaza solicitudes automáticamente.** Es necesario mantener activo el worker:

```bash
php artisan queue:work --queue=sat
```

Configura `.env` (ver bloque "PAC Edicom" en `.env.example`): `EDICOM_BASE_URL`,
autenticación y un par `EDICOM_{RFC}_USER` / `EDICOM_{RFC}_PASSWORD` por empresa.

## ⚠️ Pendiente de cablear con Edicom

El esqueleto está completo y funcionando, pero la forma exacta del request /
response es **provisional**. Al tener la documentación de tu cuenta Edicom,
ajusta los puntos marcados con `TODO(EDICOM)` en `EdicomClient.php`:

1. **Autenticación** (`token()` / `http()`): endpoint y dónde viene el token, o
   cambia `EDICOM_AUTH_TIPO` a `apikey` / `basic`.
2. **Consulta de pendientes** (`consultarPendientes()` + `normalizarPendiente()`):
   parámetros de la petición, ruta del arreglo en el JSON y nombres de campos
   (uuid, rfcEmisor, fechaSolicitud, motivo, ...).
3. **Responder** (`responder()`): cuerpo del POST (¿Edicom firma con el CSD por
   ti o debes mandar certificado/sello?) y nombres del acuse en la respuesta.

Mientras tanto, el resto del módulo (UI, bitácora, permisos, cron) no necesita
cambios: todo consume las estructuras normalizadas que devuelve `EdicomClient`.
