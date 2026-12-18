# Módulo: Auditoría Preventiva Fiscal

**Ubicación en el sistema:** Bóveda Fiscal Digital  
**Permiso requerido:** `analisis-fiscal`  
**URL de entrada:** `/analisis-fiscal/report`

---

## 1. Propósito

Este módulo actúa como un **auditor fiscal preventivo automatizado**. Su objetivo es detectar inconsistencias y riesgos en los CFDIs de un contribuyente *antes* de que presente sus declaraciones mensuales, evitando:

- Requerimientos del SAT por diferencias en IVA o ISR
- Revisiones electrónicas automatizadas
- Multas por complementos de pago no emitidos
- Deducciones rechazadas por falta de soporte documental

La pregunta central que responde el módulo es:

> **"Si el SAT revisara a este contribuyente hoy, ¿qué problemas detectaría?"**

---

## 2. Arquitectura del Módulo

```
resources/views/analisis-fiscal/report.blade.php       ← Formulario de entrada
          │
          │ POST /analisis-fiscal/dashboard
          ▼
app/Http/Controllers/AnalisisFiscalController.php
          │
          ├── Consulta MongoDB (EmitidasSAT + RecibidasSAT)
          ├── normalizar() → array estandarizado por documento
          ├── app/Services/MotorRiesgoFiscal.php  ← Motor de reglas
          ├── computarSimulacion()                ← IVA y ISR estimados
          ├── computarConciliacion()              ← PUE vs PPD vs Cobrado
          ├── computarConcentracion()             ← Top clientes/proveedores
          └── generarChecklist()                  ← Acciones antes de declarar
                    │
                    ▼
resources/views/analisis-fiscal/dashboard.blade.php    ← Dashboard de resultados
```

### Archivos del módulo

| Archivo | Responsabilidad |
|---|---|
| `app/Http/Controllers/AnalisisFiscalController.php` | Orquestación: queries, normalización, llamada al motor, preparación de vistas |
| `app/Services/MotorRiesgoFiscal.php` | Motor de reglas fiscales: genera alertas y score |
| `resources/views/analisis-fiscal/report.blade.php` | Formulario RFC + rango de fechas |
| `resources/views/analisis-fiscal/dashboard.blade.php` | Dashboard ejecutivo completo |
| `database/seeders/AnalisisFiscalPermissionSeeder.php` | Alta del permiso `analisis-fiscal` en Sysadmin |

---

## 3. Flujo de Procesamiento

```
1. El usuario selecciona RFC y rango de fechas
2. AnalisisFiscalController::viewDashboard()
   2a. Cambia la base MongoDB al RFC del contribuyente
   2b. Consulta EmitidasSAT (tipos I, E, P, N) en el rango
   2c. Consulta RecibidasSAT (tipos I, E, P) en el rango
   2d. Normaliza cada documento con normalizar() → array plano estandarizado
3. MotorRiesgoFiscal::analizar()
   3a. Aplica 9 reglas fiscales sobre el array normalizado
   3b. Genera lista de alertas con nivel, descripción, impacto y recomendación
   3c. Calcula el Score Fiscal (0–100)
4. computarSimulacion()  → Estimación IVA neto + ISR provisional
5. computarConciliacion() → Cruce PUE / PPD / Complementos de pago
6. computarConcentracion() → Top 5 clientes y Top 5 proveedores
7. generarChecklist() → Lista de acciones personalizada según alertas
8. Se renderiza el dashboard con todos los resultados
```

---

## 4. Normalización de Documentos

Antes de aplicar cualquier regla, todos los documentos se reducen a un array plano uniforme a través de `AnalisisFiscalController::normalizar()`. Esto desacopla el motor de reglas de la estructura exacta del CFDI en MongoDB.

**Estructura normalizada por documento:**

```php
[
    'uuid'              => string,   // UUID del TFD en minúsculas
    'fecha'             => string,   // YYYY-MM-DD
    'tipo'              => string,   // I | E | P | N
    'rfcEmisor'         => string,   // Mayúsculas
    'rfcReceptor'       => string,   // Mayúsculas
    'nombreReceptor'    => string,
    'nombreEmisor'      => string,
    'subtotal'          => float,
    'total'             => float,
    'descuento'         => float,
    'metodoPago'        => string,   // PUE | PPD
    'formaPago'         => string,   // 01, 03, 04, 28, etc.
    'usoCFDI'           => string,
    'status'            => string,   // Vigente | Cancelado
    'iva16'             => float,    // IVA trasladado tasa ≥ 0.15
    'iva0'              => float,    // IVA trasladado tasa < 0.15
    'isrRet'            => float,    // Retención ISR (impuesto 001)
    'ivaRet'            => float,    // Retención IVA (impuesto 002)
    'uuidsRelacionados' => string[], // Solo para tipo P: UUIDs de facturas pagadas
    'importesPagados'   => float[],  // @imppagado por cada doctorelacionado
]
```

La extracción de IVA maneja arrays y objetos únicos (patrón `isset($node['@impuesto']) ? [$node] : array_values(...)`). Los complementos de pago soportan versiones `pago10` y `pago20`.

---

## 5. Motor de Reglas Fiscales (`MotorRiesgoFiscal`)

### 5.1 Score Fiscal

El score comienza en **100** y se penaliza por cada alerta disparada:

| Nivel | Penalización por alerta |
|---|---|
| Alto | −20 puntos |
| Medio | −10 puntos |
| Bajo | −4 puntos |

El score mínimo es 0. El significado del resultado:

| Score | Semáforo | Interpretación |
|---|---|---|
| 85 – 100 | 🟢 Verde | Riesgo bajo. Situación fiscal saludable |
| 60 – 84 | 🟡 Amarillo | Riesgo moderado. Revisar alertas antes de declarar |
| 40 – 59 | 🟠 Naranja | Riesgo alto. Correcciones necesarias |
| 0 – 39 | 🔴 Rojo | Crítico. Alta probabilidad de problemas ante el SAT |

### 5.2 Estructura de cada Alerta

```php
[
    'codigo'         => 'CANC-001',          // Identificador único de la regla
    'nivel'          => 'alto',              // alto | medio | bajo
    'categoria'      => 'Cancelaciones',     // Agrupación temática
    'descripcion'    => string,              // Qué se detectó (lenguaje contable)
    'montoRiesgo'    => float,               // Importe monetario involucrado
    'impacto'        => string,              // Consecuencia fiscal y fundamento legal
    'recomendacion'  => string,              // Acción concreta a tomar
    'evidencia'      => array[],             // Top documentos involucrados (UUID, fecha, RFC, total)
]
```

### 5.3 Catálogo de Reglas

#### CANC-001 — Tasa de Cancelación Alta (🔴 Alto)
- **Condición:** Facturas tipo I canceladas > 20% del total de facturas tipo I
- **Fundamento:** Los modelos de riesgo del SAT comparan tasa de cancelación por sector
- **Cálculo:** `(count canceladas / count total_I) × 100 > 20`
- **Impacto:** Puede desencadenar revisión electrónica o cuestionamiento de materialidad

#### CANC-002 — Tasa de Cancelación Moderada (🟡 Medio)
- **Condición:** Facturas tipo I canceladas entre 10% y 20%
- **Fundamento:** Tendencia que puede escalar a revisión si es persistente
- **Cálculo:** `(count canceladas / count total_I) × 100 > 10`

#### CANC-003 — Cancelaciones Extemporáneas (🟡 Medio)
- **Condición:** Facturas tipo I canceladas cuya fecha de emisión es > 30 días antes de hoy
- **Fundamento:** Las cancelaciones después de 30 días requieren aceptación del receptor (Art. 29-A CFF). Generan inconsistencias en declaraciones ya presentadas.
- **Acción:** Verificar aceptación del receptor; evaluar declaración complementaria

#### PPD-001 — PPD sin Complemento > 60 días (🔴 Alto)
- **Condición:** Facturas vigentes tipo I con `metodoPago=PPD` cuyo UUID no aparece en ningún complemento de pago, y la fecha de emisión supera los 60 días
- **Fundamento:** Si el cobro ya ocurrió y no se emitió complemento, hay IVA trasladado no declarado. Multa por no emitir: $17,020–$97,330 MXN por CFDI (Art. 83 CFF)
- **Cálculo UUID cubierto:** Se construye un set de todos los `@iddocumento` de los `doctorelacionado` de los complementos de pago vigentes del periodo

#### PPD-002 — PPD sin Complemento 30-60 días (🟡 Medio)
- **Condición:** Igual que PPD-001 pero con antigüedad entre 30 y 60 días
- **Fundamento:** Puede generar diferencias en la conciliación DIOT vs declaración mensual

#### CONC-001 — Concentración en un Cliente > 60% (🔴 Alto)
- **Condición:** Un solo RFC receptor concentra más del 60% del total facturado vigente (tipo I)
- **Fundamento:** Activa análisis de vinculación y precios de transferencia (Art. 179 LISR). Si ese cliente entra al 69-B, el impacto es total
- **Cálculo:** `max(monto_por_cliente) / sum(total_I_vigentes) > 0.60`

#### CONC-002 — Concentración en Top 3 Clientes > 80% (🟡 Medio)
- **Condición:** Los 3 principales clientes acumulan > 80% del total facturado
- **Fundamento:** Puede indicar empresa de propósito específico o relaciones no declaradas

#### DUP-001 — CFDIs Duplicados Potenciales (🟡 Medio)
- **Condición:** Dos facturas vigentes tipo I con mismo `rfcReceptor`, mismo `total` (±$0.01) y fechas a ≤ 3 días de diferencia
- **Fundamento:** El SAT detecta duplicados automáticamente en el cruce de declaraciones. Pueden inflar artificialmente los ingresos declarados
- **Complejidad:** O(n²) — solo se ejecuta con ≥ 2 documentos

#### MET-001 — Inconsistencia PPD + Efectivo (🔵 Bajo)
- **Condición:** Facturas vigentes tipo I con `metodoPago=PPD` y `formaPago=01` (Efectivo)
- **Fundamento:** El pago en efectivo es por definición de exhibición única. PPD+Efectivo es una combinación inválida según Art. 29-A fracción VII-b del CFF

#### DEDU-001 — Gastos PPD sin Soporte de Pago (🟡 Medio)
- **Condición:** Facturas *recibidas* vigentes tipo I con `metodoPago=PPD` cuyo UUID no aparece en ningún complemento de pago recibido
- **Fundamento:** Sin complemento del proveedor no se puede acreditar el IVA ni deducir el gasto (Art. 27 fracc. III LISR y Art. 5 LIVA)

#### CONC-003 — Concentración en un Proveedor > 70% (🔵 Bajo)
- **Condición:** Un solo proveedor concentra > 70% de los gastos deducibles vigentes
- **Fundamento:** Riesgo EFOS: si ese proveedor entra al 69-B, la totalidad de esas deducciones quedan en riesgo

---

## 6. Simulación de Declaración Mensual

**Método:** `computarSimulacion()`  
**Base de cálculo:** Devengado (no flujo de caja)

### IVA

```
IVA Neto = IVA Trasladado 16% (facturas emitidas vigentes tipo I)
         - IVA Acreditable 16% (facturas recibidas vigentes tipo I)
         - IVA Retenido por Clientes (retención 002 en emitidas)
```

Si `IVA Neto > 0` → **A PAGAR al SAT**  
Si `IVA Neto < 0` → **A FAVOR del contribuyente** (saldo a compensar/devolver)

### ISR Provisional (Persona Moral, tasa 30%)

```
Utilidad Fiscal = Subtotal facturas emitidas tipo I vigentes
               - Subtotal facturas recibidas tipo I vigentes

ISR Provisional = Utilidad Fiscal × 30%
ISR Neto        = ISR Provisional - ISR Retenido por Clientes
```

> **Nota:** Esta es una estimación orientativa. No incluye pérdidas de ejercicios anteriores, deducciones especiales (PTU, inversiones), ni pagos provisionales previos. Para la determinación definitiva, el contador debe usar los papeles de trabajo completos.

---

## 7. Conciliación PUE / PPD

**Método:** `computarConciliacion()`

Clasifica las facturas emitidas vigentes tipo I en tres grupos:

| Grupo | Descripción |
|---|---|
| PUE | Pago en una sola exhibición (cobrado al emitir) |
| PPD con complemento | Cobro diferido documentado con complemento de pago |
| PPD sin complemento | **Cartera pendiente o riesgo de complemento faltante** |

El importe total cobrado vía complementos de pago se calcula sumando los `@imppagado` individuales de cada `doctorelacionado` en los complementos tipo P vigentes del periodo.

---

## 8. Checklist Pre-Declaración

**Método:** `generarChecklist()`

Genera una lista personalizada de entre 8 y 10 puntos basada en las alertas activas. Cada punto tiene:

- **Estado:** ✅ Cubierto | ❌ Pendiente
- **Prioridad:** Alto / Medio / Bajo
- **Acción concreta:** Texto accionable para el contador

Los ítems marcados como ❌ corresponden directamente a alertas disparadas por el motor. Los ítems ✅ son informativos o están correctos.

---

## 9. Instalación y Activación

### 1. Registrar el permiso
```bash
php artisan db:seed --class=AnalisisFiscalPermissionSeeder
```

### 2. Asignar a otros roles (si es necesario)
```php
// En tinker o en un seeder adicional
$role = \Spatie\Permission\Models\Role::where('name', 'Contador')->first();
$perm = \Spatie\Permission\Models\Permission::where('name', 'analisis-fiscal')->first();
$perm->assignRole($role);
```

### 3. Acceso
El menú lateral mostrará **"Auditoría Preventiva"** bajo `@can('analisis-fiscal')`.  
URL directa: `GET /analisis-fiscal/report`

---

## 10. Extensión del Motor de Reglas

Para agregar una nueva regla fiscal al `MotorRiesgoFiscal`:

```php
// 1. Agregar el método privado en MotorRiesgoFiscal.php
private function riesgoNuevaRegla(array $emitidas): void
{
    // ... lógica de detección ...

    $this->alerta(
        'COD-XXX',           // Código único
        'medio',             // nivel: alto | medio | bajo
        'Categoría',         // Agrupación temática
        'Descripción...',    // Qué se detectó
        $montoInvolucrado,   // float: importe en riesgo
        'Impacto fiscal...',  // Fundamento legal y consecuencia
        'Acción recomendada...', // Qué debe hacer el contador
        $evidencia           // array opcional de documentos [[uuid, fecha, receptor, total]]
    );
}

// 2. Llamar el método desde analizar()
public function analizar(array $emitidas, array $recibidas): array
{
    // ... reglas existentes ...
    $this->riesgoNuevaRegla($emitidas);
    // ...
}
```

Los pesos de penalización se controlan centralmente en la constante `PESO`:
```php
private const PESO = ['alto' => 20, 'medio' => 10, 'bajo' => 4];
```

---

## 11. Limitaciones Conocidas

| Limitación | Descripción | Solución futura |
|---|---|---|
| Lista 69-B | No consulta en tiempo real la lista de EFOS/EDOS del SAT | Integrar API o importación periódica del archivo del SAT |
| Base devengado | La simulación fiscal no considera base efectiva (PPD cobrado) | Usar `computarConciliacion()` para ajustar el IVA a base efectiva |
| Nómina | Los documentos tipo N no entran en el análisis de concentración ni en la simulación ISR | Agregar regla de nómina (tasa IMSS, ratio nómina/ingresos) |
| Tipo de cambio | No ajusta montos en USD a MXN para la simulación | Incorporar TC de cada documento para conversión |
| Declaraciones previas | No tiene acceso a las declaraciones ya presentadas | Integrar con módulo de declaraciones si existe |
| Regímenes especiales | Asume persona moral tasa 30% (LISR Art. 9) | Parametrizar por régimen fiscal del contribuyente |
