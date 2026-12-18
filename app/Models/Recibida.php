<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use MongoDB\Laravel\Eloquent\Model;

class Recibida extends Model
{
    use ExponeMongoId;

    protected $connection = 'mongodb';
    protected $table = 'RecibidasSAT';
        
    // Permitir todos los campos para la asignación masiva
    protected $guarded = [];

}
