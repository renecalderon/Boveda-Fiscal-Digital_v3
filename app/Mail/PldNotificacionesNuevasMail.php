<?php

namespace App\Mail;

use App\Models\PldSincronizacion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * Aviso de notificaciones nuevas detectadas en el buzón PLD (SPPLD) de una
 * empresa. Sin adjuntos: se descargan desde Bóveda (queda en la bitácora).
 */
class PldNotificacionesNuevasMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param Collection<int, \App\Models\PldNotificacion> $notificaciones
     */
    public function __construct(
        public PldSincronizacion $sincronizacion,
        public Collection $notificaciones,
    ) {
    }

    public function envelope(): Envelope
    {
        $n = $this->notificaciones->count();

        return new Envelope(
            subject: sprintf('Nueva%s notificaci%s SPPLD — %s (%d)',
                $n === 1 ? '' : 's', $n === 1 ? 'ón' : 'ones', $this->sincronizacion->rfc, $n),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.pld_notificaciones_nuevas',
            with: [
                'empresa' => $this->sincronizacion->empresa,
                'urlBandeja' => route('notificaciones-pld.index', [
                    'empresa_id' => $this->sincronizacion->empresa_id,
                    'estado'     => 'nueva',
                ]),
            ],
        );
    }
}
