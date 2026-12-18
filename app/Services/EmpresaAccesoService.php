<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

class EmpresaAccesoService
{
    public function empresas(User $usuario): Collection
    {
        return $usuario->sucursales()
            ->with('empresa')
            ->get()
            ->pluck('empresa')
            ->filter()
            ->unique('id')
            ->sortBy('razonsocial', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    public function empresaIds(User $usuario): array
    {
        return $this->empresas($usuario)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function rfcs(User $usuario): array
    {
        return $this->empresas($usuario)
            ->pluck('rfc')
            ->map(fn (string $rfc) => strtoupper($rfc))
            ->all();
    }

    public function puedeAccederEmpresa(User $usuario, ?int $empresaId): bool
    {
        if ($empresaId === null || $empresaId < 1) {
            return false;
        }

        return $usuario->sucursales()
            ->whereHas('empresa', fn ($query) => $query->where('id', $empresaId))
            ->exists();
    }

    public function puedeAccederRfc(User $usuario, string $rfc): bool
    {
        $rfc = strtoupper(trim($rfc));

        return $usuario->sucursales()
            ->whereHas('empresa', fn ($query) => $query->where('rfc', $rfc))
            ->exists();
    }

    public function empresaAutorizada(User $usuario, int $empresaId): ?Empresa
    {
        return $this->empresas($usuario)->firstWhere('id', $empresaId);
    }

    public function empresaAutorizadaOFallar(User $usuario, int $empresaId): Empresa
    {
        $empresa = $this->empresaAutorizada($usuario, $empresaId);

        if (!$empresa) {
            throw new AuthorizationException('No tienes acceso a la empresa seleccionada.');
        }

        return $empresa;
    }

    public function empresaAutorizadaPorRfc(User $usuario, string $rfc): ?Empresa
    {
        $rfc = strtoupper(trim($rfc));

        return $this->empresas($usuario)
            ->first(fn (Empresa $empresa) => strtoupper($empresa->rfc) === $rfc);
    }
}
