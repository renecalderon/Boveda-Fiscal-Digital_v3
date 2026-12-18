# Módulo: Asistente de IA (Asistente CFDI)

**Ubicación en el sistema:** Bóveda Fiscal Digital → menú lateral **Asistente CFDI**  
**Permiso requerido:** `asistente-cfdi` (seeder `AsistenteCfdiPermissionSeeder`)  
**URL de entrada:** `/asistente/chat`  
**Proveedor:** Claude (Anthropic Messages API), configurado en `config/asistente.php`

---

## 1. Propósito

Un chat que trabaja **sobre los datos reales del contribuyente**, no sobre generalidades.
Responde cinco tipos de necesidad:

1. **Analizar los CFDIs en vivo.** "¿Cuánto facturé en marzo?", "¿quiénes son mis 10
   principales clientes?", "¿qué PPD siguen sin cobrarse?" — el asistente consulta y
   contesta con cifras en la misma respuesta, sin que el usuario tenga que generar antes
   un reporte y volver con él.
2. **Explicar cómo calcula la plataforma.** "¿Cómo se determina el ISAN?", "¿qué incluye
   la columna Saldo?" — el asistente lee el código fuente del proyecto y explica la lógica
   real, citando archivo y líneas.
3. **Resolver dudas fiscales de México**, con búsqueda web opcional para reglas y tasas
   vigentes.
4. **Generar archivos** en el módulo *Mis Reportes*: el export completo de CFDIs, o un
   documento Excel/CSV con los resultados del análisis que acaba de hacer.
5. **Leer los archivos que el usuario adjunta** al chat: imágenes, PDF, CSV y Excel.

El principio de diseño es constante: **el modelo decide QUÉ; el backend ejecuta el CÓMO.**
El modelo nunca arma consultas crudas contra Mongo ni toca el sistema de archivos: elige
entre parámetros de una whitelist y el servidor los traduce a operaciones acotadas.

---

## 2. Arquitectura

```
resources/views/asistente/chat.blade.php          ← UI del chat (AJAX)
          │
          │ POST /asistente/chat
          ▼
app/Http/Controllers/ChatAsistenteController.php
          │  · valida y arma el turno de usuario (adjuntos + texto)
          │  · historial en SESIÓN (api + vista)
          ▼
app/Services/AsistenteCfdiService.php             ← Loop de tool-use con Claude
          │
          ├── consultar_cfdis ──────────► AsistenteConsultaService
          │                                   └── porLotes() de ReporteCfdiService
          │                                        └── Mongo (EmitidasSAT / RecibidasSAT)
          │
          ├── exportar_consulta ───────► AsistenteConsultaService + AsistenteReporteService
          │                                   └── tabular() → xlsx (sin reescribir cifras)
          │
          ├── generar_reporte_datos ────► AsistenteReporteService
          │                                   └── ReportExport + GenerarReporteExcelJob (cola)
          │
          ├── generar_documento ────────► AsistenteReporteService
          │                                   └── escribirXlsx() / escribirCsv() → ReportExport
          │
          ├── buscar_en_proyecto ───────┐
          ├── leer_archivo_proyecto ────┴► AsistenteCodigoService (solo lectura, whitelist)
          │
          └── web_search ───────────────► herramienta de servidor de Anthropic
```

### Archivos del módulo

| Archivo | Responsabilidad |
|---|---|
| `app/Http/Controllers/ChatAsistenteController.php` | Ciclo HTTP: validación, adjuntos, historial en sesión, `set_time_limit` del turno |
| `app/Services/AsistenteCfdiService.php` | System prompt, definición de herramientas, loop de tool-use, router y autorización por RFC |
| `app/Services/AsistenteConsultaService.php` | Análisis en vivo de CFDIs: totales, agrupaciones y listados |
| `app/Services/AsistenteReporteService.php` | Generación de archivos para *Mis Reportes* (export encolado y documento inmediato) |
| `app/Services/AsistenteCodigoService.php` | Lectura acotada del código/documentación + mapa módulo → archivos |
| `app/Services/ReporteCfdiService.php` | Pipeline compartido con los reportes: base query, filtros, `porLotes()`, `saldoPendiente()` |
| `config/asistente.php` | Modelo, capacidades, topes y límites |
| `resources/views/asistente/chat.blade.php` | Interfaz, sugerencias iniciales y badges de herramienta |
| `database/seeders/AsistenteCfdiPermissionSeeder.php` | Alta del permiso `asistente-cfdi` |

---

## 3. Herramientas

### 3.1 `consultar_cfdis` — análisis en vivo

Devuelve cifras ya calculadas dentro del mismo turno. Tres formas de análisis:

| `analisis` | Qué devuelve |
|---|---|
| `resumen` (predeterminado) | Totales del periodo + corte por tipo de comprobante (I/E/P) |
| `agrupado` | Los mismos totales desglosados por `agrupar_por`, top-N y renglón `(otros)` |
| `listado` | Comprobantes individuales: UUID, fecha, serie-folio, contraparte, importes, saldo, estado |

Métricas de cada corte: `comprobantes`, `subtotal`, `descuento`, `iva_trasladado`,
`iva_retenido`, `isr_retenido`, `total`, `saldo_pendiente` y `cancelados`.

Dimensiones de `agrupar_por`: `mes`, `dia`, `tipodecomprobante`, `metodopago`, `formapago`,
`usocfdi`, `estadosat`, `estado_pago`, `moneda`, `serie`, `contraparte` (cliente en emitidas,
proveedor en recibidas) y `claveprodserv`.

> **Nota sobre `claveprodserv`:** agrupa por concepto, no por CFDI. Ahí `comprobantes`
> cuenta conceptos y solo `subtotal`, `descuento` y `total` son significativos: los
> impuestos y el saldo son del comprobante y no se reparten entre sus conceptos. El
> resultado incluye esa advertencia para que el modelo la traslade al usuario.

**Reutiliza el pipeline de los reportes.** La consulta no reimplementa nada: llama a
`ReporteCfdiService::porLotes()`, que aplica la misma base query y **los mismos filtros
avanzados** que el Excel descargable, y usa `saldoPendiente()` para la regla de
pagado/pendiente. Consecuencia deseada: **lo que el asistente dice en el chat cuadra con
lo que sale en el reporte.** Si un filtro cambia en el módulo de reportes, cambia aquí.

### 3.2 `generar_reporte_datos` — export completo (segundo plano)

Crea un `ReportExport` y despacha `GenerarReporteExcelJob`. Es el camino para el listado
completo de CFDIs con todas las columnas del reporte; el archivo aparece en *Mis Reportes*
al terminar. Requiere que la **cola esté corriendo**.

### 3.3 `exportar_consulta` — el análisis, en archivo

Corre el mismo análisis que `consultar_cfdis` y guarda el resultado en *Mis Reportes*,
**armando la tabla en el backend**. Acepta los mismos parámetros más `titulo`, y devuelve
al modelo tanto el archivo como las cifras, para que pueda comentarlas sin volver a
consultar.

Existe por una razón medida en producción: cuando el modelo entrega un análisis con
`generar_documento`, tiene que escribir cada celda como argumento de la herramienta, y eso
tomó **96.5 s** en una sola llamada — contra ~0 s de la consulta que la alimentaba. Aquí la
tabla la arma `AsistenteConsultaService::tabular()` a partir de los datos ya calculados: es
inmediato y elimina el riesgo de equivocar una cifra al transcribirla.

La tabla se adapta al tipo de análisis: los grupos llevan clave, descripción y las nueve
métricas más un renglón **TOTAL DEL PERIODO** que la deja cuadrable; el listado lleva una
fila por comprobante; el resumen, una fila por tipo de comprobante.

### 3.4 `generar_documento` — documento a la medida (inmediato)

El contenido lo compone el propio asistente (título, descripción, columnas y filas),
para tablas que no salen de una sola consulta (comparativos entre periodos o empresas,
explicaciones tabuladas). Se escribe en el momento y
queda listo para descargar. Formatos: **`xlsx`** (predeterminado; título, descripción,
encabezados en negritas, autoajuste de columnas) o `csv` con BOM UTF-8. Tope de 5 000 filas.

Dos detalles del escritor que conviene conocer:

- Los **números se guardan como números**, no como texto, para que Excel pueda sumarlos.
- Las celdas de texto se escriben con tipo explícito de cadena (y en CSV se antepone un
  apóstrofo a las que empiezan con `=`, `+` o `@`), de modo que un valor como `=SUMA(A1)`
  quede como texto y **nunca se evalúe como fórmula** al abrir el archivo.

### 3.5 `buscar_en_proyecto` y `leer_archivo_proyecto` — cómo calcula la plataforma

Acceso de **solo lectura** al código y la documentación, para responder "¿de dónde sale
este número?" con la implementación real en vez de suposiciones. El system prompt incluye
un **mapa módulo → archivos** (`AsistenteCodigoService::MAPA_MODULOS`) para que el modelo
sepa dónde buscar sin adivinar rutas: determinación de impuestos e ISAN, análisis de
ingresos, auditoría preventiva, PPD/PUE, retenciones, nómina, refacturaciones,
contabilidad electrónica, conciliación SAT, cancelaciones y los mappers que definen
columna por columna cada Excel.

Cuando agregues un módulo nuevo, **añádelo a ese mapa**: es lo que hace que el asistente
sepa explicarlo.

---

## 4. Transporte hacia la API de Claude

La llamada va **en streaming** (SSE, `ASISTENTE_STREAM=true`). No es un adorno: sin
streaming la API retiene la respuesta hasta terminar de generarla, así que la conexión
queda muda todo el turno y un turno largo termina en

```
cURL error 28: Operation timed out after 120001 milliseconds with 0 bytes received
```

donde es imposible distinguir un modelo trabajando de una conexión caída. Con eventos, los
datos empiezan a llegar de inmediato y se pueden aplicar dos frenos reales: el presupuesto
total (`ASISTENTE_TIMEOUT_API`) y un tope de silencio de 45 s, porque la API manda `ping`
periódicos y un silencio largo ya no es paciencia, es una conexión muerta.

`ensamblarFlujo()` reconstruye los eventos en la **misma estructura** que devuelve la
llamada clásica —texto, bloques de razonamiento con su firma, `tool_use` con su JSON
troceado y los bloques de resultado de la búsqueda web— de modo que el resto del servicio
no distingue un modo del otro. `ASISTENTE_STREAM=false` conserva la llamada clásica por si
el servidor no puede abrir el flujo (requiere `allow_url_fopen`).

Los errores de red ya no llegan crudos al usuario: se traducen a un mensaje que dice
cuántos segundos se esperó y qué hacer.

### Caché del preámbulo

Una respuesta encadena varias llamadas que reenvían el mismo preámbulo: las definiciones
de herramientas y el system prompt (~10 KB). La API arma el prefijo en el orden
**herramientas → system → messages**, así que un único `cache_control` al final del bloque
`system` cubre ambos: de la segunda llamada del turno en adelante ese prefijo se lee de
caché, a una fracción del costo.

El prefijo se compara **byte a byte**: cualquier dato volátil que entre antes del punto de
corte anula la caché por completo. Lo más variable que lleva hoy el system prompt es la
fecha (cambia una vez al día) y la lista de RFC del usuario (fija durante su sesión). Al
editarlo, cuida no meter nada que cambie por petición.

Para verificar que funciona, el log de cada llamada trae `cache_lectura`. Si sale en cero
llamada tras llamada, algo está rompiendo el prefijo.

### De dónde viene la latencia

Medido en producción: las consultas a Mongo tardan **~0 s** y prácticamente todo el tiempo
de una respuesta se va en que el modelo **genere**. Una llamada que escribe la tabla de un
documento fila por fila puede acercarse a los 100 s ella sola. Por eso las palancas útiles
son, en orden: preferir `exportar_consulta` sobre `generar_documento` (el backend arma la
tabla en vez del modelo), bajar `ASISTENTE_ESFUERZO`, y la caché del preámbulo (que ataca
la entrada, no la salida).

---

## 5. Convención de importes

`consultar_cfdis` replica la convención de los mappers del reporte, y el asistente la
declara en cada respuesta:

- Importes en **MXN**; los CFDI en USD se convierten con su tipo de cambio.
- Los **egresos (tipo E)** —notas de crédito— suman en **negativo**. El total de tipo I es
  la facturación bruta y el de tipo E el descuento por notas de crédito.
- Los comprobantes de **tipo P** (complementos de pago) traen total 0 en su comprobante.
- Las **retenciones** se convierten por tipo de cambio pero no cambian de signo (igual que
  en `EmitidaMapper`).
- Los **cancelados se cuentan aparte** (`cancelados`) pero **sí suman** en los totales. Para
  ver solo vigentes hay que filtrar `estadosat=Vigente`.
- **Pagado/pendiente** (`saldoPendiente()`): un PUE se considera pagado al timbrar; el flag
  `@pagos = true` marca liquidación; en su defecto se evalúa el saldo (`@diferencia`, o
  `@total - @pagado`) con umbral de un centavo. Solo es significativo para PPD.

---

## 6. Seguridad y contención

| Riesgo | Contención |
|---|---|
| Ver datos de otra empresa | Toda herramienta con RFC lo valida contra las empresas del usuario (`sucursales → empresa`) **antes** de ejecutarse; el system prompt también lista los RFC autorizados |
| Consultas arbitrarias a Mongo | El modelo solo elige fuente, periodo y filtros de `AsistenteReporteService::WHITELIST_FILTROS`; la query la arma el backend |
| Lectura de archivos sensibles | `AsistenteCodigoService` limita a `app/`, `resources/views/`, `routes/`, `database/migrations/` y `docs/`, con extensiones de texto. Cada ruta se resuelve con `realpath` y se verifica que siga dentro de una raíz permitida: eso corta `../` y symlinks. **`.env`, `config/`, `storage/` y `vendor/` quedan fuera** |
| Escritura o ejecución desde el chat | No existe: las herramientas de código solo listan, buscan y leen |
| Inyección de fórmulas en los archivos generados | Ver §3.3 |
| Fuga de datos por el historial | La sesión guarda el historial sin el base64 de los adjuntos y recorta los resultados de herramienta desmedidos (20 000 caracteres) |

Cuando una herramienta falla devuelve `['error' => ...]` en lugar de lanzar excepción: el
asistente lee el error, se corrige e informa al usuario, sin tumbar el turno.

---

## 7. Configuración

Todo vive en `config/asistente.php` y se controla desde `.env` (ver el bloque
"Asistente de IA" en `.env.example`).

| Variable | Predeterminado | Para qué |
|---|---|---|
| `ANTHROPIC_API_KEY` | — | API key de console.anthropic.com. **No** es la suscripción de claude.ai; se factura por consumo |
| `ANTHROPIC_MODEL` | `claude-sonnet-4-6` | Modelo; `claude-haiku-4-5` es más económico |
| `ASISTENTE_THINKING` | `true` | Razonamiento adaptativo antes de responder |
| `ASISTENTE_WEB_SEARCH` / `_MAX` | `true` / `5` | Búsqueda web para reglas y tasas vigentes |
| `ASISTENTE_STREAM` | `true` | Recibe la respuesta de Claude por eventos (SSE) en vez de esperarla completa |
| `ASISTENTE_TIMEOUT_API` | `120` | Segundos de espera de una llamada a la API; **por debajo** del timeout del servidor web |
| `ASISTENTE_ESFUERZO` | *(vacío)* | Profundidad del razonamiento: `low`/`medium`/`high`/`max`. La palanca de latencia más directa |
| `ASISTENTE_CONSULTA_DATOS` | `true` | Interruptor del análisis en vivo |
| `ASISTENTE_CONSULTA_MAX_DOCS` | `20000` | Tope de comprobantes escaneados por consulta |
| `ASISTENTE_CONSULTA_MAX_FILAS` | `100` | Tope de grupos/comprobantes devueltos |
| `ASISTENTE_CONSULTA_MAX_SEGUNDOS` | `25` | Presupuesto de reloj de una consulta; al agotarse devuelve resultado parcial |
| `ASISTENTE_ACCESO_CODIGO` | `true` | Interruptor de la lectura del código |
| `ASISTENTE_MAX_TURNS` | `14` | Rondas de herramientas por respuesta |
| `ASISTENTE_TIEMPO_MAX_TURNO` | `150` | Presupuesto del turno: al agotarse contesta lo que alcanzó |
| `ASISTENTE_TIEMPO_MAX` | `220` | Segundos de `set_time_limit` del turno |

### Puesta en marcha

```bash
php artisan db:seed --class=Database\\Seeders\\AsistenteCfdiPermissionSeeder
php artisan config:clear          # imprescindible si hay config cacheada
php artisan queue:work            # necesario para generar_reporte_datos
```

---

## 8. Rendimiento y límites

- **Un solo barrido con cursor.** El análisis en vivo recorre la colección con
  `cursor()`, no con `chunkById()`. Importa: `chunkById` relanza la consulta por cada lote
  (`_id > último`) y, como el filtro de fecha/RFC **no está indexado**, cada relanzamiento
  vuelve a recorrer la colección completa. En un job en cola eso es tolerable; en una
  petición web es la diferencia entre responder y agotar el tiempo.
- **El escaneo es en PHP, por lotes de 1 000.** La memoria queda acotada al lote, no al
  periodo; el análisis `listado` además poda su buffer para no crecer con el periodo.
- **Dos frenos, no uno.** Al alcanzar `consulta_max_docs` (volumen) o
  `consulta_max_segundos` (reloj) la consulta se detiene y devuelve **lo que alcanzó**,
  marcado como parcial, y el asistente tiene instrucción de decirlo. El presupuesto de
  tiempo se aplica por partida doble: como `maxTimeMS` en MongoDB (por si el barrido se
  atora antes de entregar el primer lote) y como corte entre lotes en PHP.
- **La ganancia real está en los índices.** Sin índice sobre `comprobante.@fecha` y el RFC,
  cualquier consulta recorre la colección entera aunque el periodo sea de un día. Si los
  análisis en vivo salen parciales con frecuencia, ese es el arreglo de fondo.
### La escalera de tiempos

Un turno encadena varias llamadas a Claude con herramientas en medio, así que hay cuatro
límites en juego y **el orden entre ellos importa**. De menor a mayor:

| # | Límite | Dónde se configura | Sugerido |
|---|---|---|---|
| 1 | Una llamada a la API | `ASISTENTE_TIMEOUT_API` | 120 s |
| 2 | El turno completo | `ASISTENTE_TIEMPO_MAX_TURNO` | 150 s |
| 3 | La petición PHP | `ASISTENTE_TIEMPO_MAX` (`set_time_limit`) | 220 s |
| 4 | El servidor web | `fastcgi_read_timeout` / `ProxyTimeout` | 240 s |

El que debe dispararse primero es el **2**: ahí el asistente deja de iterar y contesta
diciendo qué alcanzó a hacer. Los otros son redes de seguridad, y cada una debe ser más
holgada que la anterior.

Si el **4** se dispara antes que el 3, el usuario recibe un **504** sin explicación *y* el
proceso PHP sigue vivo reteniendo el **lock de la sesión**, así que el siguiente mensaje
del chat se queda esperando y también falla. Dos errores seguidos suelen ser una sola
causa. Por eso `set_time_limit` va por debajo del timeout del servidor web: si algo se
desborda, conviene que muera PHP —liberando la sesión— y no el proxy.
- El costo del API sube con el análisis en vivo (más turnos y más tokens de entrada). Si
  hace falta contenerlo: bajar `ASISTENTE_MAX_TURNS`, bajar `consulta_max_filas` o cambiar
  a un modelo más económico.

---

## 9. Diagnóstico

| Síntoma | Causa probable |
|---|---|
| "ANTHROPIC_API_KEY no está configurada" | Falta la key, o hay config cacheada de antes: `php artisan config:clear` |
| El asistente dice que no puede consultar un RFC | Ese RFC no está entre las sucursales/empresas del usuario |
| Las cifras salen en cero | La base de Mongo de ese RFC no existe o no tiene CFDIs en el periodo |
| Los reportes quedan "pendientes" para siempre | No hay worker de cola corriendo |
| El chat truena a los ~60 s | Timeout de nginx/PHP-FPM por debajo de `ASISTENTE_TIEMPO_MAX` |
| "Error de comunicación con el servidor" | El AJAX no recibió JSON: 504/502 del servidor web, o un error de PHP. Revisa `storage/logs/laravel.log` y el log del servidor web; el chat ya distingue el código HTTP en el mensaje |
| `cURL error 28 ... 0 bytes received` de api.anthropic.com | El turno tardó más que `ASISTENTE_TIMEOUT_API`. Con `ASISTENTE_STREAM=true` no debería volver a verse; si aparece, es conectividad de salida del servidor hacia Anthropic |
| Dos mensajes seguidos fallan y el tercero funciona | La primera petición siguió viva en el servidor reteniendo el lock de sesión; la segunda se quedó esperando. Atacar la lentitud de la primera, no la segunda |
| Los análisis salen siempre parciales | Falta índice en Mongo sobre `comprobante.@fecha` + RFC, o el periodo es demasiado amplio |
| El asistente inventa cifras | Revisar que `ASISTENTE_CONSULTA_DATOS` esté activo: sin la herramienta solo le queda su conocimiento general |
| Nuevas variables de `.env` sin efecto | Config cacheada dentro del contenedor (`bootstrap/cache/config.php`) |

---

## 10. Al extender el módulo

- **Filtro nuevo de CFDI:** agrégalo a `WHITELIST_FILTROS`, impleméntalo en
  `aplicarFiltrosAdicionales()` de Emitidas/Recibidas y descríbelo en `esquemaFiltros()`.
  Con eso queda disponible a la vez en el análisis en vivo y en el export.
- **Dimensión nueva de agrupación:** agrégala a `AsistenteConsultaService::AGRUPACIONES` y
  al `match` de `acumularGrupo()`. El enum de la herramienta se genera solo desde la constante.
- **Módulo nuevo en la plataforma:** añádelo a `MAPA_MODULOS` y a la lista de módulos del
  system prompt, para que el asistente sepa explicarlo y dónde está su cálculo.
- **Herramienta nueva:** defínela en `getToolDefinitions()`, enrútala en
  `ejecutarHerramienta()` (validando el RFC si toca) y agrégale su badge en
  `chat.blade.php`, en el `@switch` de Blade y en el mapa `iconos` de JavaScript.
