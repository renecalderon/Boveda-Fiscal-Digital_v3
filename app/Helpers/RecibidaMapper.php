<?php

namespace App\Helpers;

/**
 * Mapper para facturas Recibidas.
 * La estructura CFDI es idéntica a las Emitidas; reutilizamos EmitidaMapper.
 */
class RecibidaMapper extends EmitidaMapper
{
    // Hereda headings(), toRow() y obtenerCategoria() sin cambios.
}
