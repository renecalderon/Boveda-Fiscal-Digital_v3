# -*- coding: utf-8 -*-
"""
Formato común de los tutoriales en Word del proyecto.

Los tutoriales son documentación *para quien usa el sistema*, no para quien lo
programa (eso vive en docs/*.md). Cada tutorial es un script de Python que
describe su contenido llamando a estos ayudantes, de modo que el .docx se puede
regenerar en cualquier momento y todos salen con el mismo aspecto.

Uso:
    from _estilo import *
    doc = documento("Credenciales FIEL", "Carga y validación de la e.firma")
    h1(doc, "¿Para qué sirve?")
    parrafo(doc, "El sistema entra al portal del SAT con la **e.firma**...")
    guardar(doc, "Tutorial - Credenciales FIEL.docx")

En el texto se pueden marcar **negritas** y `código`; el resto es literal.
"""

import re
from datetime import date

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

# ── Paleta ───────────────────────────────────────────────────────────────────
AZUL         = RGBColor(0x1F, 0x3D, 0x5C)   # títulos y portada
AZUL_MEDIO   = RGBColor(0x2C, 0x6E, 0x9B)   # subtítulos
GRIS_TEXTO   = RGBColor(0x33, 0x33, 0x33)
GRIS_SUAVE   = RGBColor(0x6B, 0x6B, 0x6B)
VERDE        = RGBColor(0x1E, 0x7E, 0x34)
ROJO         = RGBColor(0xA9, 0x28, 0x28)
AMBAR        = RGBColor(0x8A, 0x60, 0x00)

# Fondos (hex sin #, como los quiere OOXML)
FONDO_CABECERA = "1F3D5C"
FONDO_NOTA     = "EAF2F8"
FONDO_AVISO    = "FDF3E0"
FONDO_PELIGRO  = "FBEAEA"
FONDO_CODIGO   = "F4F4F4"
FONDO_FILA     = "F7F9FB"

FUENTE       = "Calibri"
FUENTE_CODIGO = "Consolas"

MARCADORES = re.compile(r"(\*\*.+?\*\*|`.+?`)")


# ── Utilidades internas ──────────────────────────────────────────────────────
def _sombrear(elemento, hex_color):
    """Pinta el fondo de un párrafo o celda."""
    pr = elemento.get_or_add_pPr() if elemento.tag.endswith('}p') else elemento.get_or_add_tcPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:val'), 'clear')
    shd.set(qn('w:color'), 'auto')
    shd.set(qn('w:fill'), hex_color)
    pr.append(shd)


def _borde_inferior(parrafo, hex_color, grosor=8):
    pPr = parrafo._p.get_or_add_pPr()
    bordes = OxmlElement('w:pBdr')
    inferior = OxmlElement('w:bottom')
    inferior.set(qn('w:val'), 'single')
    inferior.set(qn('w:sz'), str(grosor))
    inferior.set(qn('w:space'), '4')
    inferior.set(qn('w:color'), hex_color)
    bordes.append(inferior)
    pPr.append(bordes)


def _escribir(parrafo, texto, color=GRIS_TEXTO, tam=11, negrita=False):
    """Vuelca el texto interpretando **negritas** y `código`."""
    for trozo in MARCADORES.split(texto):
        if not trozo:
            continue
        if trozo.startswith('**') and trozo.endswith('**'):
            run = parrafo.add_run(trozo[2:-2])
            run.bold = True
        elif trozo.startswith('`') and trozo.endswith('`'):
            run = parrafo.add_run(trozo[1:-1])
            run.font.name = FUENTE_CODIGO
            run.font.size = Pt(tam - 1)
            run.font.color.rgb = AZUL_MEDIO
            continue
        else:
            run = parrafo.add_run(trozo)
            run.bold = negrita
        run.font.name = FUENTE
        run.font.size = Pt(tam)
        run.font.color.rgb = color
    return parrafo


def _numeracion_pagina(parrafo):
    """Campo PAGE de Word (python-docx no lo expone; va a mano en XML)."""
    for atributo, texto in (('begin', None), (None, 'PAGE'), ('end', None)):
        if atributo:
            marca = OxmlElement('w:fldChar')
            marca.set(qn('w:fldCharType'), atributo)
            parrafo.add_run()._r.append(marca)
        else:
            instr = OxmlElement('w:instrText')
            instr.set(qn('xml:space'), 'preserve')
            instr.text = f' {texto} '
            parrafo.add_run()._r.append(instr)


# ── Bloques del documento ────────────────────────────────────────────────────
def documento(titulo, subtitulo, sistema="Bóveda Fiscal Digital", version=None):
    """Crea el documento con su portada y el pie de página."""
    doc = Document()

    seccion = doc.sections[0]
    seccion.top_margin = Cm(2.2)
    seccion.bottom_margin = Cm(2.2)
    seccion.left_margin = Cm(2.5)
    seccion.right_margin = Cm(2.5)

    normal = doc.styles['Normal']
    normal.font.name = FUENTE
    normal.font.size = Pt(11)
    normal.font.color.rgb = GRIS_TEXTO

    # Portada
    doc.add_paragraph()
    doc.add_paragraph()

    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    run = p.add_run(sistema.upper())
    run.font.name = FUENTE
    run.font.size = Pt(12)
    run.font.color.rgb = AZUL_MEDIO
    run.bold = True

    p = doc.add_paragraph()
    run = p.add_run(titulo)
    run.font.name = FUENTE
    run.font.size = Pt(34)
    run.font.color.rgb = AZUL
    run.bold = True
    p.paragraph_format.space_after = Pt(2)

    p = doc.add_paragraph()
    run = p.add_run(subtitulo)
    run.font.name = FUENTE
    run.font.size = Pt(15)
    run.font.color.rgb = GRIS_SUAVE
    p.paragraph_format.space_after = Pt(10)
    _borde_inferior(p, "2C6E9B", grosor=12)

    doc.add_paragraph()
    datos = [("Documento", "Tutorial de uso"),
             ("Dirigido a", "Personal con permisos de administración"),
             ("Fecha", date.today().strftime("%d/%m/%Y"))]
    if version:
        datos.append(("Versión", version))

    tabla = doc.add_table(rows=0, cols=2)
    tabla.alignment = WD_TABLE_ALIGNMENT.LEFT
    for etiqueta, valor in datos:
        fila = tabla.add_row().cells
        _escribir(fila[0].paragraphs[0], etiqueta, color=GRIS_SUAVE, tam=10, negrita=True)
        _escribir(fila[1].paragraphs[0], valor, tam=10)
    tabla.columns[0].width = Cm(4.5)
    tabla.columns[1].width = Cm(10)

    # Pie con número de página
    pie = seccion.footer.paragraphs[0]
    pie.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = pie.add_run(f"{sistema} · {titulo}    ")
    run.font.name = FUENTE
    run.font.size = Pt(8)
    run.font.color.rgb = GRIS_SUAVE
    _numeracion_pagina(pie)
    for run in pie.runs:
        run.font.name = FUENTE
        run.font.size = Pt(8)
        run.font.color.rgb = GRIS_SUAVE

    doc.add_page_break()
    return doc


def h1(doc, texto):
    """Título de sección. Abre siempre con espacio y regla inferior."""
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(18)
    p.paragraph_format.space_after = Pt(8)
    run = p.add_run(texto)
    run.font.name = FUENTE
    run.font.size = Pt(18)
    run.font.color.rgb = AZUL
    run.bold = True
    _borde_inferior(p, "C9D6E2")
    return p


def h2(doc, texto):
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(12)
    p.paragraph_format.space_after = Pt(4)
    run = p.add_run(texto)
    run.font.name = FUENTE
    run.font.size = Pt(13.5)
    run.font.color.rgb = AZUL_MEDIO
    run.bold = True
    return p


def parrafo(doc, texto):
    p = doc.add_paragraph()
    p.paragraph_format.space_after = Pt(8)
    return _escribir(p, texto)


def pasos(doc, lista):
    """Pasos numerados: la instrucción en negrita y el detalle debajo."""
    for i, elemento in enumerate(lista, start=1):
        titulo, detalle = elemento if isinstance(elemento, (tuple, list)) else (elemento, None)
        p = doc.add_paragraph()
        p.paragraph_format.left_indent = Cm(0.8)
        p.paragraph_format.space_after = Pt(2 if detalle else 6)
        run = p.add_run(f"{i}. ")
        run.bold = True
        run.font.color.rgb = AZUL_MEDIO
        run.font.name = FUENTE
        _escribir(p, titulo, negrita=True)
        if detalle:
            d = doc.add_paragraph()
            d.paragraph_format.left_indent = Cm(1.4)
            d.paragraph_format.space_after = Pt(8)
            _escribir(d, detalle, color=GRIS_SUAVE, tam=10.5)


def vinetas(doc, lista):
    for texto in lista:
        p = doc.add_paragraph(style='List Bullet')
        p.paragraph_format.left_indent = Cm(0.9)
        p.paragraph_format.space_after = Pt(3)
        _escribir(p, texto)


def tabla(doc, encabezados, filas, anchos=None):
    t = doc.add_table(rows=1, cols=len(encabezados))
    t.style = 'Table Grid'
    t.alignment = WD_TABLE_ALIGNMENT.LEFT

    for celda, titulo in zip(t.rows[0].cells, encabezados):
        _sombrear(celda._tc, FONDO_CABECERA)
        p = celda.paragraphs[0]
        p.paragraph_format.space_before = Pt(3)
        p.paragraph_format.space_after = Pt(3)
        run = p.add_run(titulo)
        run.bold = True
        run.font.name = FUENTE
        run.font.size = Pt(10)
        run.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)

    for n, fila in enumerate(filas):
        celdas = t.add_row().cells
        for celda, valor in zip(celdas, fila):
            if n % 2 == 1:
                _sombrear(celda._tc, FONDO_FILA)
            p = celda.paragraphs[0]
            p.paragraph_format.space_before = Pt(2)
            p.paragraph_format.space_after = Pt(2)
            _escribir(p, str(valor), tam=10)

    if anchos:
        for columna, ancho in zip(t.columns, anchos):
            columna.width = Cm(ancho)
            for celda in columna.cells:
                celda.width = Cm(ancho)

    doc.add_paragraph().paragraph_format.space_after = Pt(2)
    return t


def nota(doc, texto, tipo="info"):
    """Recuadro destacado. tipo: info | aviso | peligro | exito."""
    estilos = {
        "info":    (FONDO_NOTA,    AZUL_MEDIO, "Nota"),
        "aviso":   (FONDO_AVISO,   AMBAR,      "Importante"),
        "peligro": (FONDO_PELIGRO, ROJO,       "Cuidado"),
        "exito":   ("EAF6EC",      VERDE,      "Listo"),
    }
    fondo, color, etiqueta = estilos[tipo]

    t = doc.add_table(rows=1, cols=1)
    t.alignment = WD_TABLE_ALIGNMENT.LEFT
    celda = t.rows[0].cells[0]
    _sombrear(celda._tc, fondo)

    p = celda.paragraphs[0]
    p.paragraph_format.space_before = Pt(4)
    p.paragraph_format.space_after = Pt(4)
    run = p.add_run(f"{etiqueta.upper()}  ")
    run.bold = True
    run.font.name = FUENTE
    run.font.size = Pt(9)
    run.font.color.rgb = color
    _escribir(p, texto, tam=10.5)

    doc.add_paragraph().paragraph_format.space_after = Pt(2)
    return t


def codigo(doc, texto):
    """Bloque de comandos en monoespaciada sobre fondo gris."""
    for linea in texto.strip("\n").split("\n"):
        p = doc.add_paragraph()
        p.paragraph_format.left_indent = Cm(0.5)
        p.paragraph_format.space_after = Pt(0)
        p.paragraph_format.space_before = Pt(0)
        _sombrear(p._p, FONDO_CODIGO)
        run = p.add_run(linea or " ")
        run.font.name = FUENTE_CODIGO
        run.font.size = Pt(9.5)
        run.font.color.rgb = GRIS_TEXTO
    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def guardar(doc, ruta):
    doc.save(ruta)
    print(f"Generado: {ruta}")
