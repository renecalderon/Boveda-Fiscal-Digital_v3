<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

trait RelacionaModelosSql
{
    protected function belongsToSql($related, $foreignKey = null, $ownerKey = null, $relation = null): BelongsTo
    {
        $relation ??= debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];

        $instance = new $related;
        $instance->setConnection($instance->getConnectionName() ?: config('database.default'));

        $foreignKey ??= Str::snake($relation) . '_' . $instance->getKeyName();
        $ownerKey ??= $instance->getKeyName();

        return $this->newBelongsTo(
            $instance->newQuery(),
            $this,
            $foreignKey,
            $ownerKey,
            $relation
        );
    }
}
