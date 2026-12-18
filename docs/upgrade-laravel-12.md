# Actualización de Laravel 8 → 12

Rama: `upgrade/laravel-12`. Se salta de Laravel 8.83.29 (EOL desde enero de 2023)
a Laravel 12.65.0 sobre PHP 8.4.

## Por qué se aterriza en 12 y no en 10

El plan inicial contemplaba una escala intermedia en Laravel 10. No es posible:
Composer bloquea la instalación de **toda** la rama 10.x y 11.x porque arrastran
advisories de seguridad sin parche (`PKSA-mdq4-51ck-6kdq` / CVE-2026-48019, CRLF
injection en la regla `email`, que afecta a todo `<12.60.0`). Al estar esas ramas
fuera de soporte no existe versión corregida, así que la versión instalable más
antigua es Laravel 12.61.1. Se fija `^12.65`.

`composer audit --locked` sobre el lock resultante no reporta advisories.

## Cambios de dependencias

| Antes | Ahora | Motivo |
|---|---|---|
| `laravel/framework ^8.75` | `^12.65` | — |
| `jenssegers/mongodb ^3.8` | `mongodb/laravel-mongodb ^5.9` | El paquete se renombró; 3.x topa en L8 |
| `mongodb/mongodb ^1.21` | `^2.0` | La extensión instalada es `ext-mongodb 2.2.1`; la 1.x exigía `^1.21` |
| `fruitcake/laravel-cors ^2.0` | *(eliminado)* | CORS es nativo desde L9 |
| `laravelcollective/html ^6.2` | *(eliminado)* | Abandonado, topa en L10 |
| `facade/ignition ^2.5` | `spatie/laravel-ignition ^2.9` | Reemplazo oficial |
| `livewire/livewire ^2.10` | `^3.8` | — |
| `spatie/laravel-permission ^5.5` | `^6.25` | — |
| `laravel/sanctum ^2.11` | `^4.3` | — |
| `laravel/ui ^3.4` | `^4.6` | — |
| `barryvdh/laravel-dompdf ^2.2` | `^3.0` | — |
| `league/flysystem-aws-s3-v3 ^1.0` | `^3.0` | L12 exige Flysystem 3 |
| `phpunit/phpunit ^9.5` | `^11.5` | — |
| `nunomaduro/collision ^5.10` | `^8.6` | — |

Sin cambios: `maatwebsite/excel`, `smalot/pdfparser`, `chillerlan/php-qrcode`,
`phillipsdata/vin` y los tres paquetes `phpcfdi/*`.

### `minimum-stability` y `platform`

- `minimum-stability` pasó de `dev` a `stable`. Con `dev` el resolutor elegía
  `laravel/framework 10.x-dev` en lugar de una versión publicada.
- Se añadió `config.platform` con `php 8.4.19` y `ext-mongodb 2.2.1` para que el
  lock se resuelva contra el runtime real de los contenedores y no contra el PHP
  de quien ejecute `composer update`. **Si producción corre otra versión de PHP o
  de la extensión, hay que ajustar estos valores.**

## Cambios de código

### MongoDB

- Los 4 modelos (`Emitida`, `Recibida`, `EmitidaMetadata`, `RecibidaMetadata`)
  cambian `Jenssegers\Mongodb\Eloquent\Model` por `MongoDB\Laravel\Eloquent\Model`.
- **`protected $collection` ya no existe: ahora es `protected $table`.** Es el
  cambio más peligroso del upgrade porque falla en silencio — Eloquent no lanza
  error, simplemente resuelve el nombre de colección por convención
  (`Emitida` → `emitidas`), consulta una colección inexistente y devuelve 0
  documentos. Se detectó comparando `Emitida::count()` (0) contra
  `countDocuments()` sobre la colección real (100,984).
- APIs deprecadas actualizadas (emitían `E_USER_DEPRECATED`):
  `getMongoDB()` → `getDatabase()`, `getMongoClient()` → `getClient()`,
  `selectDatabase()` → `getDatabase()`, `selectCollection()` → `getCollection()`.
- **`toArray()` dejó de exponer `_id`: el atributo se renombra a `id` durante la
  hidratación.** Es la segunda trampa silenciosa del upgrade. Se corrige con el
  trait `App\Traits\ExponeMongoId`, aplicado a los 4 modelos, que restaura la
  clave `_id` al serializar. Se prefirió eso a reescribir los ~12 consumidores.

  Qué se rompía en concreto:
  - [`ReporteSatVsErpController`](../app/Http/Controllers/ReporteSatVsErpController.php):
    10 sitios. El peor es el `array_udiff` de la línea 167, que comparaba
    `null <=> null` para todo par: consideraba **todos** los documentos iguales y
    devolvía cero discrepancias entre la metadata del SAT y los documentos SAT,
    justo lo contrario de lo que el reporte debe detectar.
  - [`AnalisisNominaController:299`](../app/Http/Controllers/AnalisisNominaController.php):
    el UUID salía vacío y el `continue` descartaba todos los documentos, así que
    el ZIP de nómina se generaba **vacío** (538 KB tras la corrección).

  Formas que **sí** siguen funcionando y no se tocaron: `where('_id', ...)`,
  `whereIn('_id', ...)`, `$modelo->_id`, `pluck('_id')` y `$modelo['_id']`.

### Kernel HTTP

- `Fruitcake\Cors\HandleCors` → `Illuminate\Http\Middleware\HandleCors`.
- `Spatie\Permission\Middlewares\*` → `Middleware\*` (singular en v6).
- `$routeMiddleware` → `$middlewareAliases`.

### laravelcollective/html

Reemplazado por HTML plano en 16 vistas. Los formularios ahora llevan `@csrf` y
`@method(...)` explícitos; los campos que estaban ligados con `Form::model()`
usan `old('campo', $modelo->campo)` y los checkboxes usan `@checked(...)`.

### Livewire 2 → 3

- `config/livewire.php` se publica con `class_namespace` apuntando a
  `App\Http\Livewire` para no mover los 3 componentes ni romper
  `@livewire('users')`.
- **`wire:model` pasó a ser diferido en v3.** Los 3 usos del proyecto filtran
  dentro de `render()`, así que se cambiaron a `wire:model.live` para conservar
  el comportamiento de v2 (búsqueda de usuarios, búsqueda de VIN y el selector de
  RFC de cancelaciones recibidas).
- `@livewireStyles` / `@livewireScripts` y `$paginationTheme = 'bootstrap'`
  siguen soportados; no se tocaron.

### Otros

- `config/permission.php` se reemplaza por el de spatie v6 (el proyecto no tenía
  personalizaciones). **Los nombres de tabla no cambian**, así que los 63
  permisos y el rol Sysadmin existentes siguen funcionando sin migración.
- `phpunit.xml`: `<coverage processUncoveredFiles>` ya no existe en PHPUnit 11;
  el bloque pasa a `<source>`.

## Lo que deliberadamente NO se tocó

- **Estructura de directorios.** L11 introdujo un esqueleto nuevo, pero es
  opcional: `app/Http/Kernel.php`, el array `providers` de `config/app.php` y
  `resources/lang` siguen soportados en L12 (verificado en el código del
  framework). Migrar el esqueleto es ruido innecesario en este upgrade.
- **`Paginator::useBootstrap()`** en `AppServiceProvider`. Ya apuntaba a
  Bootstrap 4 en L8, así que el upgrade no cambia nada. Pasarlo a
  `useBootstrapFive()` alinearía la paginación con el Bootstrap 5 del front, pero
  es un cambio visual, no del upgrade.
- **Laravel Mix.** Sigue funcionando; migrar a Vite es independiente.
- **`docker/7.4`, `docker/8.0`, `docker/8.1`.** Son runtimes de Sail sin ningún
  compose que los referencie; el proyecto corre sobre laradock.

## Verificación ejecutada

Sobre una copia del proyecto con el vendor de L12, montada en un contenedor con
PHP 8.4.19 + `ext-mongodb` 2.2.1, conectada a las bases de datos reales:

| Prueba | Resultado |
|---|---|
| `php artisan about` | Laravel 12.65.0 / Livewire 3.8.3 / spatie 6.25.0 |
| `php artisan route:list` | 166 rutas, aliases de middleware resuelven |
| `php artisan view:cache` | 143 vistas Blade compilan |
| `php artisan config:cache` | OK |
| `vendor/bin/phpunit` | 13 tests, 26 assertions, OK |
| Permisos/roles contra MySQL | 63 permisos, Sysadmin con 63, `can()` resuelve |
| Colecciones Mongo | 100,984 / 47,645 / 100,984 / 55,570 documentos |
| Consulta con `BsonRegex` | 1,839 vigentes + 30 cancelados = 1,869 (cuadra con `aggregate`) |
| `Model::raw()` + `aggregate` | Funciona en PHP 8.4 |
| HTTP sobre 9 rutas | Todas 200, incluidas las 16 vistas reescritas |
| Componente Livewire | Renderiza con `wire:snapshot` de v3 y `wire:model.live` |

### Verificación en laradock contra datos reales

Con el proyecto ya instalado en el entorno normal (workspace de laradock,
PHP 8.4.20):

- **Determinación de impuestos**: se recalcularon 6 meses con L12 y se
  compararon contra los payloads serializados bajo L8. Los 3 cuyos payloads son
  posteriores a la última reescritura de sus agregados (meses 1, 2 y 6) salieron
  **idénticos**. Los 3 restantes (meses 3, 4 y 5) difieren por cambios de datos
  ocurridos después de congelarse el payload, no por la migración:
  - `ingresos_isr`: los payloads son del 18–20 de julio y los agregados se
    reescribieron el 28 de julio.
  - `cancelaciones` de mayo: un documento se reclasificó de "Factura PPD" a
    "Factura Seminuevos PPD" porque la serie **UM** se dio de alta en el catálogo
    el 20 de julio. Los totales se conservan exactamente
    (201,920.64 + 517,241.38 = 719,162.02; 10 + 1 = 11). El documento es serie UM,
    emitido el 21-abr y cancelado el 4-may, por eso cae en la cédula de mayo.
  - `flujo_iva` de mayo: 110 complementos de pago emitidos después del 18 de julio.
- **Reportes ejercitados por HTTP** (todos 200): conciliación SAT, conteo de
  CFDIs, tabla de emitidas y recibidas, análisis de nómina / ingresos / PUE / PPD
  / retenciones, refacturaciones, complementos de pago emitidas y recibidas,
  dashboard de determinación.
- **Exports**: Excel de determinación, PUE, PPD, nómina, ingresos y retenciones;
  PDF de determinación (1.3 MB); ZIP de nómina (538 KB).

**Único reporte sin verificar: SAT vs ERP.** Requiere el SQL Server de la agencia
(`ALDEN_BI_sqlsrv`, 13.77.103.149:1441) y desde laradock la conexión da
`Login timeout expired`. El driver ODBC 18 carga y la consulta se arma bien, así
que es alcanzabilidad de red, no código — pero **hay que probarlo donde sí haya
acceso al ERP**, sobre todo porque es el reporte con más sitios afectados por lo
del `_id`.

## Pendiente antes de desplegar

1. `composer install` en el entorno destino (el `vendor/` local sigue en L8).
2. `php artisan config:clear && view:clear && route:clear` — **los cachés de L8
   son incompatibles**; `bootstrap/cache/packages.php` y `services.php` deben
   borrarse o el arranque falla con `Class "Facade\Ignition\IgnitionServiceProvider" not found`.
3. Reiniciar los workers de cola (`boveda-worker-sat.service`): el código viejo
   queda residente en memoria.
4. Confirmar que la versión de PHP y de `ext-mongodb` en producción coincide con
   el bloque `config.platform` de `composer.json`.

## Regresión manual sugerida

El proyecto tiene 5 archivos de test para 170 archivos PHP, así que la suite no
cubre casi nada. Conviene revisar a mano, en este orden de riesgo:

1. **Módulos que leen Mongo** (los afectados por el cambio `$collection` → `$table`):
   reporte de emitidas y recibidas, conciliación SAT, reporte SAT vs ERP,
   determinación de impuestos, análisis de nómina, conteo de CFDIs. Verificar que
   los totales no salgan en cero.
2. **Las 16 vistas reescritas**: alta/edición de usuarios (incluidos los
   checkboxes de sucursales y roles), roles, permisos, marcas, tarifas ISAN y los
   botones de Eliminar de cada índice.
3. **Los 3 componentes Livewire**: búsqueda de usuarios, búsqueda de VIN, y el
   selector de RFC en cancelaciones recibidas.
4. **Colas**: `ActualizarEstadoSatJob`, `GenerarDeterminacionJob`,
   `GenerarDeterminacionDetalleJob`, `GenerarReporteExcelJob`,
   `NormalizarVigentesJob`.
5. **Scraper del SAT con FIEL** y el timbrado/cancelación vía PAC.

## Siguiente paso opcional

Laravel 13 ya está publicado y todas las dependencias de este `composer.json`
declaran `^13`. El salto 12 → 13 es pequeño comparado con este.
