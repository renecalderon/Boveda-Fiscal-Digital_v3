{{-- Aviso de notificaciones PLD nuevas. Estilos en línea para clientes de correo. --}}
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #222; max-width: 760px;">
    <div style="background: #1f4e3d; color: #fff; padding: 14px 18px; font-size: 18px; font-weight: bold;">
        Nueva{{ $notificaciones->count() === 1 ? '' : 's' }} notificaci{{ $notificaciones->count() === 1 ? 'ón' : 'ones' }} SPPLD
    </div>
    <div style="padding: 16px 18px; border: 1px solid #ddd; border-top: 0;">
        <p style="margin-top: 0;">
            Se detect{{ $notificaciones->count() === 1 ? 'ó' : 'aron' }} <strong>{{ $notificaciones->count() }}</strong>
            notificaci{{ $notificaciones->count() === 1 ? 'ón nueva' : 'ones nuevas' }} en el buzón del Portal de Prevención de
            Lavado de Dinero (SPPLD) del SAT para:
        </p>
        <p style="margin: 0 0 12px 0;">
            <strong>{{ $empresa?->razonsocial }}</strong><br>
            RFC: <span style="font-family: monospace;">{{ $sincronizacion->rfc }}</span>
        </p>

        <p style="background: #fff8e1; border-left: 4px solid #f0ad4e; padding: 8px 12px; font-size: 13px;">
            La consulta al módulo de Notificaciones se realizó el
            <strong>{{ $sincronizacion->consulta_sat_at?->timezone('America/Mexico_City')->format('d/m/Y \a \l\a\s H:i') }}</strong>.
            Según el SPPLD, las notificaciones se consideran efectuadas el día en que se consulta dicho módulo:
            revisa su contenido y los plazos que correspondan.
        </p>

        <table cellpadding="6" cellspacing="0" style="border-collapse: collapse; width: 100%; font-size: 13px;">
            <thead>
                <tr style="background: #1f4e3d; color: #fff; text-align: left;">
                    <th style="border: 1px solid #1f4e3d;">Folio</th>
                    <th style="border: 1px solid #1f4e3d;">Emisión</th>
                    <th style="border: 1px solid #1f4e3d;">Tipo</th>
                    <th style="border: 1px solid #1f4e3d;">Remitente</th>
                    <th style="border: 1px solid #1f4e3d;">Asunto</th>
                    <th style="border: 1px solid #1f4e3d;">Adjuntos</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($notificaciones as $n)
                    <tr style="background: {{ $loop->even ? '#f7f7f7' : '#fff' }};">
                        <td style="border: 1px solid #ddd; font-family: monospace;">{{ $n->folio_sat }}</td>
                        <td style="border: 1px solid #ddd; white-space: nowrap;">{{ $n->fecha_emision?->format('d/m/Y') ?? ($n->metadata['fecha_texto'] ?? '—') }}</td>
                        <td style="border: 1px solid #ddd;">{{ ucfirst($n->seccion) }}</td>
                        <td style="border: 1px solid #ddd;">{{ $n->remitente }}</td>
                        <td style="border: 1px solid #ddd;"><a href="{{ route('notificaciones-pld.show', $n) }}" style="color: #1f4e3d;">{{ $n->asunto }}</a></td>
                        <td style="border: 1px solid #ddd; text-align: center;">{{ $n->documentos_count ?? $n->documentos->count() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p style="margin: 18px 0;">
            <a href="{{ $urlBandeja }}" style="background: #1f4e3d; color: #fff; padding: 10px 16px; text-decoration: none; border-radius: 3px;">
                Ver en Bóveda Fiscal
            </a>
            &nbsp;
            <a href="https://sppld.sat.gob.mx/" style="color: #1f4e3d;">Portal SPPLD del SAT</a>
        </p>

        <p style="font-size: 12px; color: #777; margin-bottom: 0;">
            Recibes este aviso porque tienes asignado el permiso de avisos de Notificaciones PLD en Bóveda Fiscal.
            Bóveda Fiscal no abre las notificaciones en el SAT; los adjuntos se descargan desde la bandeja.
        </p>
    </div>
</div>
