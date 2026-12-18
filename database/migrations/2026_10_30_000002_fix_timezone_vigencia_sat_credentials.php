<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class FixTimezoneVigenciaSatCredentials extends Migration
{
    /**
     * ValidadorFiel guardaba valido_desde/valido_hasta en UTC (como los trae el
     * certificado) en columnas sin zona que Laravel lee en la zona de la app:
     * quedaban 6 horas adelantadas y una FIEL recién emitida aparecía como
     * "Vencida" hasta que pasaban esas horas. Se convierten a la zona de la
     * app con Carbon, que respeta el horario de verano de fechas anteriores
     * a 2022.
     */
    public function up()
    {
        $this->convertir('UTC', config('app.timezone'));
    }

    public function down()
    {
        $this->convertir(config('app.timezone'), 'UTC');
    }

    private function convertir(string $desde, string $hacia): void
    {
        DB::table('sat_credentials')
            ->where(fn ($q) => $q->whereNotNull('valido_desde')->orWhereNotNull('valido_hasta'))
            ->orderBy('id')
            ->each(function ($c) use ($desde, $hacia) {
                $cambio = [];
                foreach (['valido_desde', 'valido_hasta'] as $campo) {
                    if ($c->{$campo} !== null) {
                        $cambio[$campo] = Carbon::parse($c->{$campo}, $desde)->setTimezone($hacia)->format('Y-m-d H:i:s');
                    }
                }
                DB::table('sat_credentials')->where('id', $c->id)->update($cambio);
            });
    }
}
