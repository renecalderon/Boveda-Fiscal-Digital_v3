# Catálogo de claves vehiculares (SAT, Anexo 15)

Catálogo técnico de claves vehiculares para resolver la **propulsión** de un
vehículo por su `@clavevehicular` del CFDI, usado en el cálculo del ISAN del
módulo Determinación de Impuestos. **Solo información técnica/clasificación** —
las reglas fiscales del ISAN por propulsión/ejercicio son un asunto aparte.

## Archivos
- `claves_vehiculares.json.gz` — datos (JSON gzip, ~19,223 claves).
- `anexo15_compilado_parser.php` — parser que genera el JSON desde el PDF del SAT.

## Fuente
Anexo 15 **compilado** de la RMF (DOF 28/12/2025), sección
"C. Código de claves vehiculares", numeral **1. Registradas** (registro
acumulado). Excluye las subsecciones "a) duplicadas" y "b) erróneas".
URL: https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2026/rmf/compiladas/

## Carga
`php artisan db:seed --class=ClavesVehicularesSeeder` (idempotente, upsert por
`clave_vehicular`). Tabla: `catalogo_clave_vehicular` (ver migración
`2026_07_18_000001_create_catalogo_clave_vehicular_table`).

## Regenerar cuando el SAT publique un compilado más nuevo
1. Descargar el PDF compilado del Anexo 15.
2. `pdftotext -layout compilado.pdf comp.txt`
3. `php anexo15_compilado_parser.php` (genera `records_full.json`).
4. `gzip -c records_full.json > claves_vehiculares.json.gz`
5. Re-correr el seeder.

## Clasificación de propulsión
Por palabras clave sobre la descripción (HEV/PHEV/EV/FCEV/DIESEL; default
GASOLINA), con `MH`=Mild Hybrid y, si no hay palabra clave pero la clave es
dígito 6/9 (híbrido/eléctrico en el código SAT), se marca `DESCONOCIDO` +
`requiere_revision_isan=1` para no asumir combustible. Vehículos pesados sin
"diesel" declarado quedan GASOLINA con nota en `observaciones` (posible diésel).
