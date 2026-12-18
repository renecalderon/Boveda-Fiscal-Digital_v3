# OCR de la tarifa ISAN (circular AMDA)

El módulo **Tarifa ISAN** (`App\Services\IsanTarifaParser`) lee el PDF de la
circular AMDA. La tabla de la tarifa (5 tramos) y la nota del 7% vienen como
**imagen**, así que se extraen por OCR. El resto (año, exención, rango 50%) sale
del texto del PDF.

## Dependencias del sistema

El OCR necesita dos binarios en el runtime **donde corre PHP** (contenedor
`php-fpm` para la subida vía web, y `workspace` si se parsea por CLI/artisan):

- **poppler-utils** → `pdfimages` (extrae las imágenes embebidas del PDF)
- **tesseract-ocr** → `tesseract` (OCR de esas imágenes)

Sin ellos, el parser **degrada con gracia**: devuelve solo los valores de texto
(año, exención, rango 50%) y deja los tramos vacíos para captura manual. No hay
error; solo no autocompleta la tabla.

### Instalación (Debian/Ubuntu, como en laradock)

```bash
apt-get update && apt-get install -y poppler-utils tesseract-ocr
```

### Persistente en laradock

Los contenedores viven en `~/laradock`. Para que el paquete sobreviva a un
rebuild, agregar en los Dockerfiles de **workspace** y **php-fpm**
(`~/laradock/php-fpm/Dockerfile`, `~/laradock/workspace/Dockerfile`) un bloque:

```dockerfile
RUN apt-get update && apt-get install -y poppler-utils tesseract-ocr \
    && apt-get clean && rm -rf /var/lib/apt/lists/*
```

y reconstruir: `docker compose build php-fpm workspace && docker compose up -d`.

En producción, agregar los mismos paquetes a la imagen/servidor de PHP.

## Rutas de binarios (opcional)

Por defecto se usan `pdfimages` y `tesseract` del `PATH`. Se pueden sobreescribir
por variables de entorno si están en otra ruta:

```
PDFIMAGES_BIN=/usr/bin/pdfimages
TESSERACT_BIN=/usr/bin/tesseract
```

## Notas

- El OCR es **best-effort**: puede no leer alguna celda (números adyacentes muy
  parecidos). Las celdas no reconocidas quedan vacías, se **marcan en rojo** y se
  listan en el paso "Revisar" para que el usuario las capture del PDF antes de
  guardar. Nunca se guarda sin revisión humana.
- El límite del 7% (nota bajo la tabla) sí se lee de forma confiable.
