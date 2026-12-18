# Tutoriales en Word

Documentación **para quien usa el sistema**, en `.docx` para poder repartirla a
usuarios finales. Es distinta de los `docs/*.md`, que documentan la
arquitectura para quien programa.

## Cómo están hechos

Cada tutorial es un script de Python que describe su contenido; el `.docx` se
genera desde ahí. Así el documento es reproducible, versionable y todos salen
con el mismo formato.

```
docs/tutoriales/
  _estilo.py                          Formato común (portada, títulos, tablas, recuadros)
  credenciales-fiel.py                Contenido de un tutorial
  Tutorial - Credenciales FIEL.docx   Salida, regenerable
```

## Generar

Requiere `python-docx`. Como las Python del sistema suelen estar protegidas
(PEP 668), conviene un entorno virtual:

```bash
python3 -m venv /tmp/venv-docx
/tmp/venv-docx/bin/pip install python-docx
/tmp/venv-docx/bin/python docs/tutoriales/credenciales-fiel.py
```

## Escribir uno nuevo

Copie un script existente como plantilla. Los ayudantes de `_estilo.py`:

| Función | Para qué |
|---|---|
| `documento(titulo, subtitulo)` | Crea el archivo con portada y pie de página |
| `h1(doc, texto)` / `h2(doc, texto)` | Títulos de sección y subsección |
| `parrafo(doc, texto)` | Texto corrido |
| `pasos(doc, [(titulo, detalle), ...])` | Instrucciones numeradas |
| `vinetas(doc, [...])` | Lista con viñetas |
| `tabla(doc, encabezados, filas, anchos)` | Tabla con cabecera azul y filas alternas |
| `nota(doc, texto, tipo)` | Recuadro: `info`, `aviso`, `peligro`, `exito` |
| `codigo(doc, texto)` | Bloque de comandos en monoespaciada |
| `guardar(doc, ruta)` | Escribe el `.docx` |

En el texto se admite `**negrita**` y `` `código` ``.

## Estructura recomendada

La que sigue `credenciales-fiel.py`, ajustando lo que no aplique:

1. Para qué sirve el módulo
2. Antes de empezar (requisitos)
3. Cómo entrar (ruta del menú)
4. Entender la pantalla (columnas, distintivos de color)
5. La tarea principal, paso a paso
6. Cómo leer el resultado
7. Qué hacer si falla — tabla *mensaje → causa → solución*
8. Las demás acciones, una sección por cada una
9. Cómo se resguarda la información
10. Preguntas frecuentes
11. Anexo técnico (comandos de terminal)

Dos criterios de redacción: hablar de lo que el usuario ve en pantalla, no de
clases ni tablas de base de datos; y que cada mensaje de error que el sistema
puede mostrar aparezca en la tabla de problemas con su solución.
