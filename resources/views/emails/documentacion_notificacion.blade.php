<p>Hola {{ $proveedor->user->name ?? 'Usuario' }},</p>
<p>El documento <strong>{{ $documento->tipo_documento }}</strong> del proveedor <strong>{{ $proveedor->razon_social }}</strong> ha sido <strong>{{ $mensaje }}</strong>.</p>
@if($documento->observaciones)
    <p><strong>Observaciones:</strong> {{ $documento->observaciones }}</p>
@endif
<p>Revisa el sistema para más detalles.</p>