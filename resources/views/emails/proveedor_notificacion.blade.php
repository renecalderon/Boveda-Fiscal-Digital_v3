<p>Hola {{ $proveedor->user->name }},</p>
<p>Se han realizado los siguientes cambios en el proveedor <strong>{{ $proveedor->razon_social }}</strong>:</p>
<ul>
    @foreach($notificaciones as $mensaje)
        <li>{{ $mensaje }}</li>
    @endforeach
</ul>
<p>Si tienes dudas, contacta al administrador.</p>