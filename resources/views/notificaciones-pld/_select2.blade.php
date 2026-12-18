{{-- Select2 con el tema bootstrap4 de AdminLTE (mismo patrón que emitidas/consulta-cfdi). --}}
<script>
    $(function () {
        $('.select2').select2({ theme: 'bootstrap4' });

        // Selects que envían su formulario al cambiar.
        $('select.select2[data-autosubmit="1"]').on('change', function () {
            this.form.submit();
        });
    });
</script>
