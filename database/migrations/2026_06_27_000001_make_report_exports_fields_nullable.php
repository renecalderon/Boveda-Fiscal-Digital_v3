<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permite documentos generados por el asistente (tipo "documento") que no están
 * atados a un RFC ni a un periodo de fechas: rfc, fecha_inicial y fecha_final
 * pasan a ser nullable. Los reportes de emitidas/recibidas siguen llenándolos.
 *
 * Usa ALTER TABLE directo de MySQL para no requerir doctrine/dbal (no instalado).
 */
class MakeReportExportsFieldsNullable extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE report_exports MODIFY rfc VARCHAR(20) NULL');
        DB::statement('ALTER TABLE report_exports MODIFY fecha_inicial DATE NULL');
        DB::statement('ALTER TABLE report_exports MODIFY fecha_final DATE NULL');
    }

    public function down()
    {
        DB::statement('ALTER TABLE report_exports MODIFY rfc VARCHAR(20) NOT NULL');
        DB::statement('ALTER TABLE report_exports MODIFY fecha_inicial DATE NOT NULL');
        DB::statement('ALTER TABLE report_exports MODIFY fecha_final DATE NOT NULL');
    }
}
