{{-- Editor enriquecido del contenido de la novedad.

     Usa Summernote, que ya viene con AdminLTE: no agrega dependencias. La
     clave es onImageUpload, que Summernote dispara tanto al pegar una captura
     del portapapeles como al arrastrar un archivo o usar el botón de imagen.
     Sin ese callback, Summernote incrustaría la imagen en base64 dentro del
     contenido, que es justo lo que no queremos guardar en la base. --}}
<script src="{{ asset('adminlte/plugins/summernote/summernote-bs4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/summernote/lang/summernote-es-ES.min.js') }}"></script>
<script>
    $(function () {
        const rutaSubida = '{{ route('novedades.admin.imagen') }}';
        const token = '{{ csrf_token() }}';
        // Tope real del servidor, no el que nos gustaría: PHP rechaza el
        // archivo antes de que Laravel lo vea si excede upload_max_filesize.
        const maxKb = {{ \App\Services\NovedadImagenes::maxKb() }};
        const tiposPermitidos = @json(\App\Services\NovedadImagenes::MIMES);

        function avisar(mensaje, tipo) {
            if (window.toastr) {
                toastr[tipo || 'error'](mensaje);
            } else if (tipo !== 'success') {
                alert(mensaje);
            }
        }

        function subirImagen(archivo, editor) {
            // Se revisa aquí lo que el servidor no alcanzaría a contestar: por
            // encima del tope, PHP corta la petición y la respuesta no trae
            // ningún mensaje aprovechable.
            if (archivo.size > maxKb * 1024) {
                avisar(
                    'La imagen pesa ' + Math.round(archivo.size / 1024) + ' KB y el máximo es ' +
                    maxKb + ' KB. Recórtala o guárdala como JPG antes de insertarla.'
                );
                return;
            }

            if (archivo.type && tiposPermitidos.indexOf(archivo.type) === -1) {
                avisar('Sólo se admiten imágenes PNG, JPG o WEBP.');
                return;
            }

            const $editor = $(editor);

            // El rango se captura ahora, mientras sigue siendo válido: durante
            // la subida el foco se va (el diálogo de imagen lo roba, y el
            // usuario puede hacer clic en otro lado), y sin rango la inserción
            // no tiene dónde ocurrir. Por lo mismo el editor NO se deshabilita:
            // deshabilitarlo descarta la selección.
            const rango = $editor.summernote('createRange');

            const datos = new FormData();
            datos.append('imagen', archivo);
            datos.append('_token', token);

            $.ajax({
                url: rutaSubida,
                method: 'POST',
                data: datos,
                contentType: false,
                processData: false,
                success: function (respuesta) {
                    insertarImagen($editor, rango, respuesta.url);
                },
                error: function (xhr) {
                    avisar(mensajeDeError(xhr));
                }
            });
        }

        /**
         * Devuelve el cursor a donde estaba y coloca la imagen ahí.
         *
         * Se usa insertNode con un <img> propio —lo que recomienda la
         * documentación de Summernote para subidas al servidor— en vez de
         * insertImage, que depende de que el editor conserve el foco.
         */
        function insertarImagen($editor, rango, url) {
            $editor.summernote('focus');

            if (rango) {
                try {
                    rango.select();
                } catch (e) {
                    // Si el rango ya no es válido se inserta al final, que es
                    // preferible a no insertar nada.
                }
            }

            const imagen = document.createElement('img');
            imagen.src = url;
            imagen.style.maxWidth = '100%';

            try {
                $editor.summernote('insertNode', imagen);
            } catch (e) {
                $editor.summernote('pasteHTML', '<img src="' + url + '" style="max-width:100%">');
            }
        }

        /**
         * Traduce la respuesta del servidor a algo accionable. Sin esto, un
         * 413 o un 419 se ven igual que un error cualquiera y no hay pista de
         * qué corregir.
         */
        function mensajeDeError(xhr) {
            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors && xhr.responseJSON.errors.imagen) {
                return xhr.responseJSON.errors.imagen[0];
            }

            if (xhr.status === 413) {
                return 'El servidor rechazó la imagen por su tamaño. Prueba con una más ligera.';
            }

            if (xhr.status === 419) {
                return 'La sesión expiró o la imagen superó el límite del servidor. Recarga la página e inténtalo de nuevo.';
            }

            if (xhr.status === 403) {
                return 'No tienes permiso para subir imágenes.';
            }

            return 'No se pudo subir la imagen (error ' + xhr.status + ').';
        }

        $('#contenido').summernote({
            lang: 'es-ES',
            height: 380,
            placeholder: 'Describe la novedad. Puedes pegar capturas de pantalla con Ctrl+V.',
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'italic', 'underline', 'clear']],
                ['color', ['color']],
                ['para', ['ul', 'ol', 'paragraph']],
                ['table', ['table']],
                ['insert', ['link', 'picture', 'hr']],
                ['view', ['undo', 'redo', 'codeview', 'fullscreen']]
            ],
            callbacks: {
                onImageUpload: function (archivos) {
                    for (let i = 0; i < archivos.length; i++) {
                        subirImagen(archivos[i], this);
                    }
                },
                // Summernote no dispara onImageUpload al soltar archivos en
                // algunos navegadores; este atajo cubre el arrastrar y soltar.
                onDrop: function (evento) {
                    const archivos = evento.originalEvent.dataTransfer.files;

                    if (!archivos || !archivos.length) {
                        return;
                    }

                    evento.preventDefault();

                    for (let i = 0; i < archivos.length; i++) {
                        subirImagen(archivos[i], this);
                    }
                }
            }
        });

        $('.select2-novedades').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'Todos'
        });
    });
</script>
