<?php

namespace App\Traits;

/**
 * Conserva el UUID bajo la clave "_id" al serializar el modelo.
 *
 * jenssegers/mongodb exponía el identificador del documento como "_id" en
 * toArray()/toJson(). A partir de mongodb/laravel-mongodb 4.x el atributo se
 * renombra a "id" durante la hidratación, así que todo el código que lee
 * $doc['_id'] sobre el resultado de toArray() obtiene null en silencio: no
 * lanza error, sólo deja de encontrar el UUID.
 *
 * Este trait restaura la forma original (clave "_id", sin "id") para no tener
 * que reescribir cada consumidor. El acceso por propiedad ($modelo->_id y
 * $modelo->id) y las consultas where('_id', ...) siguen funcionando igual.
 */
trait ExponeMongoId
{
    /** @inheritdoc */
    public function attributesToArray()
    {
        $attributes = parent::attributesToArray();

        if (array_key_exists('id', $attributes) && !array_key_exists('_id', $attributes)) {
            // Se antepone para que "_id" quede primero, como en la versión anterior.
            $attributes = ['_id' => $attributes['id']] + $attributes;
            unset($attributes['id']);
        }

        return $attributes;
    }
}
