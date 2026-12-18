<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use MongoDB\Laravel\Eloquent\Model;

class RecibidaMetadata extends Model
{
    use ExponeMongoId;

    protected $connection = 'mongodb';
    protected $table = 'RecibidasSATMetadata';

    protected $guarded = [];
}
