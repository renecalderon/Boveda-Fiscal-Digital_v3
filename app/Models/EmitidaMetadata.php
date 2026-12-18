<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use MongoDB\Laravel\Eloquent\Model;

class EmitidaMetadata extends Model
{
    use ExponeMongoId;

    protected $connection = 'mongodb';
    protected $table = 'EmitidasSATMetadata';

    // Permitir todos los campos para la asignación masiva
    protected $guarded = [];
}
