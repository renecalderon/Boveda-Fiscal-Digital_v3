<?php

namespace Tests\Unit;

use App\Models\HistorialCancelacion;
use App\Services\Cancelaciones\AuditoriaCancelacionService;
use LogicException;
use Tests\TestCase;

class AuditoriaCancelacionTest extends TestCase
{
    public function test_el_hash_es_deterministico_y_cambia_si_se_altera_el_evento(): void
    {
        $evento = [
            'solicitud_id' => ' solicitud-1 ',
            'secuencia' => 1,
            'accion' => 'confirmada',
            'hash_anterior' => hash('sha256', 'bfd-cancelaciones-v1'),
            'datos' => ['motivo' => '02'],
        ];

        $hash = AuditoriaCancelacionService::calcularHash($evento);

        $this->assertSame($hash, AuditoriaCancelacionService::calcularHash($evento));
        $evento['datos']['motivo'] = '03';
        $this->assertNotSame($hash, AuditoriaCancelacionService::calcularHash($evento));
    }

    public function test_un_evento_existente_no_se_puede_modificar(): void
    {
        $evento = new HistorialCancelacion;
        $evento->exists = true;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no admite modificaciones');

        $evento->accion = 'alterada';
        $evento->save();
    }

    public function test_un_evento_existente_no_se_puede_eliminar(): void
    {
        $evento = new HistorialCancelacion;
        $evento->exists = true;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no admite eliminaciones');

        $evento->delete();
    }
}
