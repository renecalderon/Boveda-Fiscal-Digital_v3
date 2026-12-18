<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ProveedorNotificacionMail extends Mailable
{
    use Queueable, SerializesModels;

    public $proveedor;
    public $notificaciones;

    public function __construct($proveedor, $notificaciones)
    {
        $this->proveedor = $proveedor;
        $this->notificaciones = $notificaciones;
    }

    public function build()
    {
        return $this->subject('Actualización de proveedor')
            ->view('emails.proveedor_notificacion');
    }
}
