<?php

namespace App\Services\Declaraciones;

use App\Models\Declaracion;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class DeclaracionesService
{
    public function __construct(private EmpresaAccesoService $acceso)
    {
    }

    public function consultaParaUsuario(User $usuario, array $filtros = [])
    {
        $query = Declaracion::query()->paraUsuario($usuario);

        if (!empty($filtros['empresa_id'])) {
            $empresaId = (int) $filtros['empresa_id'];

            if (!$this->acceso->puedeAccederEmpresa($usuario, $empresaId)) {
                throw new AuthorizationException('No tiene acceso a la empresa solicitada.');
            }

            $query->where('empresa_id', $empresaId);
        }

        foreach (['ejercicio', 'periodo'] as $campo) {
            if (!empty($filtros[$campo])) {
                $query->where($campo, (int) $filtros[$campo]);
            }
        }

        foreach (['tipo_declaracion', 'tipo_presentacion', 'estado_extraccion', 'estado_pago'] as $campo) {
            if (!empty($filtros[$campo])) {
                $query->where($campo, $filtros[$campo]);
            }
        }

        return $query;
    }

    public function buscar($query, ?string $termino): void
    {
        $termino = trim((string) $termino);

        if ($termino === '') {
            return;
        }

        $termino = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $termino) . '%';
        $query->where(function ($consulta) use ($termino) {
            $consulta->where('rfc', 'like', $termino)
                ->orWhere('numero_operacion', 'like', $termino)
                ->orWhere('tipo_declaracion', 'like', $termino)
                ->orWhere('tipo_presentacion', 'like', $termino);
        });
    }
}
