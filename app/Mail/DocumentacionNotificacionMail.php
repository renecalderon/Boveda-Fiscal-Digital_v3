<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class DocumentacionNotificacionMail extends Mailable
{
    use Queueable, SerializesModels;

    public $proveedor;
    public $documento;
    public $mensaje;

    public function __construct($proveedor, $documento, $mensaje)
    {
        $this->proveedor = $proveedor;
        $this->documento = $documento;
        $this->mensaje = $mensaje;
    }

    public function build()
    {
        return $this->subject('Actualización de documentación REPSE')
            ->view('emails.documentacion_notificacion');
    }
}
