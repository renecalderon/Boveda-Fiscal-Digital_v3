# -*- coding: utf-8 -*-
"""
Tutorial de uso del módulo "Credenciales FIEL".

Genera el .docx:
    python docs/tutoriales/credenciales-fiel.py
"""

import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from _estilo import (codigo, documento, guardar, h1, h2, nota, parrafo, pasos,
                     tabla, vinetas)

doc = documento(
    "Credenciales FIEL",
    "Cómo cargar y validar la e.firma con la que el sistema consulta al SAT",
)

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "1. Para qué sirve este módulo")

parrafo(doc, "Varios procesos del sistema necesitan entrar al portal del SAT en nombre de la "
             "empresa: consultar qué CFDI fueron cancelados, actualizar el estado de los "
             "comprobantes y descargar información fiscal. El SAT sólo permite ese acceso con la "
             "**e.firma** (antes llamada FIEL) de la empresa.")

parrafo(doc, "Este módulo es donde se cargan esas e.firma y donde se comprueba que siguen "
             "sirviendo. La regla del módulo es sencilla:")

nota(doc, "Ninguna credencial se guarda sin haber demostrado antes que funciona. Si alguna de las "
          "comprobaciones falla, no se almacena nada y el sistema le explica exactamente qué salió mal.",
     tipo="aviso")

h2(doc, "Qué se necesita de cada empresa")
vinetas(doc, [
    "El archivo del **certificado**, con extensión `.cer`",
    "El archivo de la **llave privada**, con extensión `.key`",
    "La **contraseña** de la llave privada (la que se definió al tramitar la e.firma)",
])

nota(doc, "No confunda la e.firma con el CSD (Certificado de Sello Digital). El CSD sirve para "
          "timbrar facturas, pero **no** permite entrar al portal del SAT. Si sube un CSD por "
          "equivocación, el sistema lo detecta y se lo indica.", tipo="peligro")

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "2. Antes de empezar")

tabla(doc,
      ["Requisito", "Detalle"],
      [
          ["Permisos", "El módulo está reservado al perfil **Sysadmin**. Si no aparece en el menú, "
                       "solicite el permiso al administrador del sistema."],
          ["Empresa dada de alta", "El RFC de la e.firma debe existir en el catálogo de empresas. "
                                   "Si no existe, la credencial se puede guardar, pero nadie podrá "
                                   "usarla y el sistema se lo advertirá."],
          ["Archivos a la mano", "Tenga localizados el `.cer` y el `.key` en su computadora. Pesan "
                                 "unos pocos kilobytes."],
          ["Contraseña correcta", "Si la contraseña no es la de la llave privada, la validación "
                                  "falla en el segundo paso."],
      ],
      anchos=[4.2, 11.3])

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "3. Cómo entrar al módulo")

pasos(doc, [
    ("Inicie sesión en el sistema."),
    ("En el menú lateral abra **Administración**.",
     "Es el grupo donde están los catálogos y la configuración general."),
    ("Elija **Credenciales FIEL**.",
     "La opción tiene un icono de llave. Si no la ve, es que su usuario no tiene el permiso."),
])

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "4. Entender el listado")

parrafo(doc, "La pantalla principal muestra todas las e.firma cargadas, una por renglón:")

tabla(doc,
      ["Columna", "Qué muestra"],
      [
          ["RFC", "El RFC de la empresa dueña de la e.firma. Si no hay una empresa registrada con "
                  "ese RFC, aparece un aviso debajo."],
          ["Razón social", "El nombre de la empresa tal como viene en el certificado, y el número "
                           "de serie del mismo."],
          ["Vigencia", "Si el certificado sigue vigente y hasta cuándo."],
          ["Última validación", "El resultado de la última comprobación y cuándo se hizo."],
          ["Cargada por", "Nombre y correo de quien subió la credencial por última vez."],
          ["Activa", "Si el sistema puede usarla. Una credencial inactiva se conserva pero no se "
                     "utiliza en los procesos."],
      ],
      anchos=[3.8, 11.7])

h2(doc, "Los distintivos de color")

tabla(doc,
      ["Distintivo", "Significado", "Qué hacer"],
      [
          ["**Vigente** (verde)", "El certificado está dentro de su periodo de validez.", "Nada."],
          ["**Por vencer** (amarillo)", "Le quedan 30 días o menos.",
           "Tramite la renovación de la e.firma ante el SAT y cárguela aquí cuando la tenga."],
          ["**Vencida** (rojo)", "El certificado ya caducó.",
           "El sistema no puede consultar al SAT con esta empresa. Renueve y vuelva a cargarla."],
          ["**Sin validar** (gris)", "Nunca se ha comprobado.",
           "Use el botón **Probar** para verificarla."],
          ["**SAT OK** (verde)", "La última prueba contra el portal del SAT fue exitosa.", "Nada."],
          ["**Falló en el SAT** (rojo)", "La última prueba no pudo completarse.",
           "Vuelva a probarla; si insiste, revise la sección de problemas."],
      ],
      anchos=[4.0, 6.2, 5.3])

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "5. Cargar una e.firma")

pasos(doc, [
    ("Pulse el botón **Cargar FIEL**, arriba a la derecha del listado.",
     "Se abre una ventana con el formulario."),
    ("Seleccione el archivo del certificado (`.cer`).",
     "Al elegirlo, el nombre del archivo aparece en el recuadro."),
    ("Seleccione el archivo de la llave privada (`.key`)."),
    ("Escriba la contraseña de la llave privada.",
     "Es la contraseña de la e.firma, no la de su usuario del sistema."),
    ("Deje marcada la casilla **Probar la conexión con el SAT**.",
     "Es lo recomendable: sin ella sólo se revisan los archivos, no que el SAT los acepte."),
    ("Deje marcada **Credencial activa** si quiere que el sistema pueda usarla desde ya."),
    ("Pulse **Validar y guardar**.",
     "El botón se bloquea y muestra «Validando con el SAT...». Tarda unos segundos porque el "
     "sistema abre una sesión real en el portal."),
])

nota(doc, "El RFC no se escribe: el sistema lo lee del propio certificado. Así es imposible "
          "asociar una e.firma al RFC equivocado.", tipo="info")

nota(doc, "Mientras aparezca «Validando con el SAT...» no cierre la ventana ni vuelva a pulsar el "
          "botón: estaría abriendo dos sesiones al mismo tiempo en el portal.", tipo="aviso")

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "6. Leer el resultado de la validación")

parrafo(doc, "Termine bien o mal, el sistema muestra un recuadro con **seis comprobaciones**, cada "
             "una con una palomita verde o una tacha roja. Así se sabe exactamente en qué punto "
             "está el problema:")

tabla(doc,
      ["#", "Comprobación", "Qué verifica"],
      [
          ["1", "Archivos legibles", "Que el `.cer` y el `.key` se recibieron completos."],
          ["2", "Contraseña y pareja .cer/.key", "Que la contraseña abre la llave y que la llave "
                                                 "corresponde a ese certificado."],
          ["3", "Tipo de certificado", "Que es una e.firma y no un CSD de sello digital."],
          ["4", "Vigencia", "Que el certificado no ha vencido, y cuántos días le quedan."],
          ["5", "Sesión en el portal del SAT", "Que el SAT acepta la credencial y autentica al RFC."],
          ["6", "Consulta de prueba", "Que una consulta real de los últimos 7 días responde y se "
                                      "puede leer."],
      ],
      anchos=[1.0, 5.5, 9.0])

h2(doc, "Por qué hay dos comprobaciones contra el SAT")

parrafo(doc, "Podría parecer que con entrar al portal (paso 5) basta. No es así: ya ocurrió que la "
             "sesión se abriera correctamente pero las consultas devolvieran listados que el "
             "sistema no lograba interpretar, y desde fuera eso se ve como «no hay resultados». "
             "Por eso el paso 6 hace una consulta de verdad y le dice cuántos CFDI encontró.")

nota(doc, "Un resultado correcto se ve así: «El SAT respondió la consulta de los últimos 7 días: "
          "1,645 CFDI(s) emitidos». El número concreto no importa; lo que importa es que el SAT "
          "contestó.", tipo="exito")

h2(doc, "Avisos que no impiden guardar")

vinetas(doc, [
    "**La e.firma vence pronto.** Si le quedan 30 días o menos, se guarda igual pero conviene "
    "iniciar la renovación.",
    "**No hay empresa registrada con ese RFC.** Se guarda, pero no se podrá usar hasta dar de alta "
    "la empresa en el catálogo.",
])

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "7. Qué hacer si la validación falla")

parrafo(doc, "Cuando algo falla, la credencial **no se guarda** y el sistema le dice el motivo con "
             "palabras claras. Estos son los mensajes más frecuentes:")

tabla(doc,
      ["Mensaje", "Causa", "Solución"],
      [
          ["No se pudo abrir la llave privada: la contraseña es incorrecta...",
           "La contraseña no corresponde a esa llave, o el archivo `.key` no es válido.",
           "Verifique la contraseña de la e.firma. Cuidado con mayúsculas y espacios al copiar."],
          ["El certificado (.cer) y la llave (.key) no son pareja",
           "Los dos archivos son de e.firma distintas.",
           "Vuelva a localizar el par correcto; suelen estar juntos en la carpeta donde se "
           "descargó la e.firma."],
          ["El certificado es un CSD...",
           "Subió el sello digital de facturación en lugar de la e.firma.",
           "Busque los archivos de la e.firma (los del trámite en el SAT con cita presencial)."],
          ["El certificado venció el dd/mm/aaaa",
           "La e.firma caducó.",
           "Renuévela ante el SAT y cargue los archivos nuevos."],
          ["El SAT no registró la sesión para este RFC",
           "El portal rechazó la credencial: puede estar revocada, el RFC no habilitado, o el "
           "portal saturado.",
           "Intente de nuevo más tarde. Si persiste, confirme con su contador que la e.firma sigue "
           "activa."],
          ["Connection error / cURL error / timeout",
           "Problema de red o portal del SAT caído.",
           "Espere y reintente. Si es urgente, cargue con la casilla del SAT desmarcada y pruebe "
           "después."],
      ],
      anchos=[4.6, 5.2, 5.7])

nota(doc, "Desmarcar **Probar la conexión con el SAT** sólo debe hacerse cuando el portal está "
          "caído. La credencial queda marcada como «Sin probar SAT» y conviene usar el botón "
          "**Probar** en cuanto el portal se restablezca.", tipo="aviso")

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "8. Probar una credencial ya cargada")

parrafo(doc, "El botón **Probar** de cada renglón vuelve a ejecutar las seis comprobaciones con "
             "los archivos que ya están guardados. No hace falta volver a subir nada ni escribir "
             "la contraseña.")

parrafo(doc, "Conviene usarlo:")
vinetas(doc, [
    "Antes de lanzar un proceso importante, como una actualización de estado de un periodo largo.",
    "Cuando un proceso falló y sospecha de la credencial.",
    "Después de que el SAT haya tenido una caída.",
])

nota(doc, "**Probar** sólo lee: nunca modifica la credencial ni los archivos. Se puede usar con "
          "toda confianza cuantas veces haga falta.", tipo="info")

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "9. Editar una credencial")

parrafo(doc, "El botón **Editar** aparece únicamente cuando hay algo que corregir. Si la "
             "credencial está vigente y su última prueba contra el SAT fue exitosa, el botón no se "
             "muestra: no hay nada que cambiar y así se evita reemplazar por error una e.firma que "
             "funciona.")

h2(doc, "Cuándo reaparece el botón")
vinetas(doc, [
    "Cuando al certificado le quedan **30 días o menos**.",
    "Cuando el certificado **ya venció**.",
    "Cuando la prueba contra el SAT **deja de pasar** (pulse antes **Probar** para detectarlo).",
    "Cuando la credencial se cargó **sin probar el SAT**.",
])

h2(doc, "Qué se puede cambiar")
parrafo(doc, "Al editar puede subir archivos nuevos, cambiar sólo la contraseña, o activar y "
             "desactivar la credencial. Tenga en cuenta dos reglas:")

vinetas(doc, [
    "**La contraseña siempre hay que escribirla**, aunque no la esté cambiando. El sistema nunca "
    "la muestra en pantalla, y la necesita para volver a validar.",
    "**El certificado debe seguir siendo del mismo RFC.** Si sube el de otra empresa, el sistema "
    "lo rechaza y le pide que dé de alta una credencial nueva.",
])

parrafo(doc, "Si deja los archivos vacíos, se revalidan los que ya están en el servidor. Es la "
             "forma de corregir únicamente una contraseña mal capturada.")

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "10. Eliminar una credencial")

parrafo(doc, "El botón **Eliminar** pide confirmación y después borra el registro **y los archivos "
             "`.cer` y `.key` del servidor**.")

nota(doc, "No hay papelera ni deshacer. Para volver a usar esa empresa habrá que subir los "
          "archivos otra vez y escribir la contraseña. Si sólo quiere que el sistema deje de "
          "usarla temporalmente, es mejor **desactivarla** desde Editar.", tipo="peligro")

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "11. Cómo se resguarda la información")

parrafo(doc, "La e.firma es la llave fiscal de la empresa, así que el módulo la trata en "
             "consecuencia:")

vinetas(doc, [
    "La **contraseña se guarda cifrada** con la llave de la aplicación; nunca se almacena ni se "
    "muestra en texto legible.",
    "Los archivos `.cer` y `.key` se guardan **fuera de la zona pública** del servidor, con "
    "permisos restringidos a la propia aplicación.",
    "Los archivos que **no pasan la validación nunca llegan a almacenarse**: se descartan al "
    "instante.",
    "El módulo está limitado al perfil **Sysadmin**, y cada carga y cada borrado quedan "
    "registrados con el usuario que los hizo.",
])

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "12. Preguntas frecuentes")

tabla(doc,
      ["Pregunta", "Respuesta"],
      [
          ["¿Puedo cargar la e.firma de varias empresas?",
           "Sí. Una por RFC. Si vuelve a cargar la de un RFC que ya existe, se reemplaza."],
          ["¿Por qué no veo el botón Editar?",
           "Porque esa credencial está vigente y pasó la prueba del SAT. Aparecerá solo cuando haya "
           "algo que corregir."],
          ["¿Cada cuánto hay que renovar?",
           "La e.firma del SAT dura cuatro años. El sistema le avisa 30 días antes con el "
           "distintivo **Por vencer**."],
          ["¿La validación consume algún trámite o folio?",
           "No. Sólo consulta; no timbra, no cancela y no modifica nada en el SAT."],
          ["¿Puedo tener una credencial cargada pero sin usar?",
           "Sí: desmarque **Credencial activa** al editarla. Se conserva pero ningún proceso la toma."],
          ["¿Qué pasa si cambio la contraseña de mi e.firma en el SAT?",
           "Hay que editarla aquí y escribir la nueva; si no, las consultas empezarán a fallar."],
      ],
      anchos=[6.0, 9.5])

# ─────────────────────────────────────────────────────────────────────────────
h1(doc, "Anexo. Validación desde la terminal")

parrafo(doc, "Para el personal técnico, la misma validación está disponible por línea de comandos, "
             "útil para revisar credenciales sin abrir el navegador o para dejarla programada:")

codigo(doc, """
# Valida una credencial ya almacenada
php artisan sat:validar-fiel ACA090512JI4

# Valida todas las credenciales activas
php artisan sat:validar-fiel --todas

# Revisa archivos sueltos antes de cargarlos
php artisan sat:validar-fiel --cer=/ruta/x.cer --key=/ruta/x.key --password=secreto

# Omite la prueba contra el portal (sólo archivos y contraseña)
php artisan sat:validar-fiel ACA090512JI4 --sin-sat

# Guarda el resultado en el registro de la credencial
php artisan sat:validar-fiel --todas --guardar
""")

parrafo(doc, "La salida repite las mismas seis comprobaciones, con palomita o tacha en cada una.")

guardar(doc, os.path.join(os.path.dirname(os.path.abspath(__file__)),
                          "Tutorial - Credenciales FIEL.docx"))
