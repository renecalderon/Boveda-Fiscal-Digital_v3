<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Binario de un adjunto PLD, deduplicado por SHA-256 (los comunicados de la
 * UIF son masivos: el mismo archivo llega a todas las empresas). Vive en el
 * disco local bajo storage/app/pld/.
 */
class PldDocumento extends Model
{
    protected $table = 'pld_documentos';

    protected $fillable = ['hash_sha256', 'ruta_storage', 'tamano', 'mime_type', 'extension'];

    protected $casts = ['tamano' => 'integer'];
}
