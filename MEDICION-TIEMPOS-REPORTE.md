# Medición de Tiempos - Reporte SAT vs ERP

## 📊 Descripción

Se ha agregado código de medición de tiempos de ejecución en el controlador `ReporteSatVsErpController` para identificar cuellos de botella y optimizar el rendimiento.

## 🔍 Funciones Monitoreadas

### Función Principal: `generar()`
Registra el tiempo total del reporte y de cada operación principal:

1. **obtenerDocumentosSATMetadata** - Consulta de metadatos en MongoDB
2. **obtenerDocumentosSAT** - Consulta completa de documentos SAT
3. **obtenerCodigoEmpresa** - Búsqueda de código de empresa en SQL Server
4. **obtenerDocumentosErp** - Consulta de documentos ERP en SQL Server
5. **obtenerSoloEnSat** - Identificación de docs solo en SAT
6. **obtenerSoloEnErp** - Identificación de docs solo en ERP
7. **obtenerDocumentosConDiferencias** - Comparación de valores

### Detalle de Sub-operaciones

#### `obtenerDocumentosSAT()`
- Configurar conexión MongoDB
- Query MongoDB Emitida (muestra cantidad de documentos)
- Procesar categorías e impuestos
- Calcular totales por categoría
- Query con Nómina

#### `obtenerSoloEnSat()`
- Extraer UUIDs ERP
- Filtrar documentos (muestra cantidad solo en SAT)
- Verificar existencia en ERP

#### `obtenerSoloEnErp()`
- Extraer y preparar UUIDs SAT
- Filtrar docs ERP (muestra cantidad solo en ERP)
- Verificar existencia en MongoDB

#### `obtenerDocumentosConDiferencias()`
- Crear índice ERP
- Comparar documentos

## 📝 Formato de Logs

Los logs se guardan en `storage/logs/laravel.log` con el siguiente formato:

```
[fecha] local.INFO: ==========================================
[fecha] local.INFO: === INICIO DE REPORTE SAT VS ERP ===
[fecha] local.INFO: ==========================================
[fecha] local.INFO: Parámetros del reporte: {"empresa":"...", "rfc":"...", ...}
[fecha] local.INFO: ✓ obtenerDocumentosSATMetadata: 0.234s
[fecha] local.INFO:   - Configurar conexión MongoDB: 0.012s
[fecha] local.INFO:   - Query MongoDB Emitida: 1.456s (150 docs)
[fecha] local.INFO:   - Procesar categorías e impuestos: 0.823s
[fecha] local.INFO:   - Calcular totales por categoría: 0.045s
[fecha] local.INFO:   - Query con Nómina: 0.089s
[fecha] local.INFO:   TOTAL obtenerDocumentosSAT: 2.425s
[fecha] local.INFO: ✓ obtenerDocumentosSAT: 2.425s
[fecha] local.INFO: ✓ obtenerCodigoEmpresa: 0.034s
[fecha] local.INFO: ✓ obtenerDocumentosErp: 1.234s
[fecha] local.INFO:   - Extraer UUIDs ERP: 0.015s
[fecha] local.INFO:   - Filtrar documentos: 0.089s (25 docs solo en SAT)
[fecha] local.INFO:   - Verificar existencia en ERP: 0.156s
[fecha] local.INFO:   TOTAL obtenerSoloEnSat: 0.260s
[fecha] local.INFO: ✓ obtenerSoloEnSat: 0.260s
[fecha] local.INFO:   - Extraer y preparar UUIDs SAT: 0.012s
[fecha] local.INFO:   - Filtrar docs ERP: 0.034s (10 docs solo en ERP)
[fecha] local.INFO:   - Verificar existencia en MongoDB: 0.089s
[fecha] local.INFO:   TOTAL obtenerSoloEnErp: 0.135s
[fecha] local.INFO: ✓ obtenerSoloEnErp: 0.135s
[fecha] local.INFO:   - Crear índice ERP: 0.008s
[fecha] local.INFO:   - Comparar documentos: 0.456s
[fecha] local.INFO:   TOTAL obtenerDocumentosConDiferencias: 0.464s
[fecha] local.INFO: ✓ obtenerDocumentosConDiferencias: 0.464s
[fecha] local.INFO: ==========================================
[fecha] local.INFO: === TIEMPO TOTAL DEL REPORTE: 5.789s ===
[fecha] local.INFO: ==========================================
```

## 📈 Cómo Interpretar los Resultados

### Identificar Cuellos de Botella
1. **Función más lenta**: La operación con mayor tiempo indica dónde optimizar
2. **Sub-operaciones lentas**: Revisar detalles dentro de cada función
3. **Cantidad de documentos**: Más documentos = más tiempo (normal)

### Tiempos Esperados (referencia)
- **Consultas MongoDB**: 0.5 - 3s (depende de cantidad de docs)
- **Consultas SQL Server**: 0.2 - 2s
- **Procesamiento de categorías**: 0.3 - 1s
- **Comparaciones**: 0.1 - 0.5s

### Señales de Alerta 🚨
- Consultas > 5s: revisar índices en base de datos
- Procesamiento > 2s: optimizar lógica de código
- Comparaciones > 1s: revisar algoritmos de búsqueda

## 🔧 Cómo Usar Esta Información

1. **Ver logs en tiempo real**:
   ```bash
   tail -f storage/logs/laravel.log
   ```

2. **Filtrar solo tiempos de reporte**:
   ```bash
   grep "REPORTE SAT VS ERP\|✓\|TOTAL" storage/logs/laravel.log
   ```

3. **Buscar reportes lentos** (>10s):
   ```bash
   grep "TIEMPO TOTAL DEL REPORTE" storage/logs/laravel.log | awk '$NF > 10'
   ```

## 💡 Recomendaciones de Optimización

1. **MongoDB**: Asegurar índices en:
   - `comprobante.cfdi:emisor.@rfc`
   - `comprobante.@fecha`
   - `comprobante.@tipodecomprobante`

2. **SQL Server**: Índices en:
   - `AldenDWHFiscal.DEmpresa`
   - `AldenDWHFiscal.DFechaEmision`
   - `AldenDWHFiscal.DUUID`

3. **Código**:
   - Limitar cantidad de documentos en consultas grandes
   - Usar paginación si es posible
   - Cache para datos frecuentes (códigos de empresa)

## 📊 Análisis de Performance

Para generar un reporte de performance, ejecutar:
```bash
php artisan route:cache
php artisan config:cache
php artisan view:cache
```

## 🐛 Debugging

Si encuentras tiempos anormalmente altos:
1. Verificar carga del servidor
2. Revisar conexiones de base de datos
3. Analizar cantidad de documentos procesados
4. Revisar logs de errores en el mismo periodo
