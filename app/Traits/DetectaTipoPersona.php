<?php

namespace App\Traits;

trait DetectaTipoPersona
{
    /**
     * Determina si un RFC corresponde a persona física o moral
     * RFC Persona Física: 13 caracteres
     * RFC Persona Moral: 12 caracteres
     *
     * @param string $rfc
     * @return string 'fisica'|'moral'
     */
    public function getTipoPersonaPorRfc($rfc)
    {
        if (empty($rfc)) {
            return 'desconocido';
        }
        
        $longitud = strlen(trim($rfc));
        
        if ($longitud === 13) {
            return 'fisica';
        } elseif ($longitud === 12) {
            return 'moral';
        }
        
        // En caso de RFC inválido o no estándar
        return 'desconocido';
    }
}