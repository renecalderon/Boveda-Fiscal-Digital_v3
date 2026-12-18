<?php

namespace App\Enums;

/**
 * Qué tan relevante es una novedad. Además de la etiqueta, define el orden en
 * que se muestran en el popup: primero lo crítico.
 */
enum ImportanciaNovedad: string
{
    case Normal     = 'normal';
    case Importante = 'importante';
    case Critica    = 'critica';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Normal     => 'Normal',
            self::Importante => 'Importante',
            self::Critica    => 'Crítica',
        };
    }

    /**
     * Clase de badge de AdminLTE con la que se pinta en listados y modal.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Normal     => 'badge-secondary',
            self::Importante => 'badge-warning',
            self::Critica    => 'badge-danger',
        };
    }

    /**
     * Color con el que se pinta el encabezado del aviso. Son los mismos de
     * los badges de AdminLTE, en hexadecimal para poder degradarlos.
     */
    public function colorFondo(): string
    {
        return match ($this) {
            self::Normal     => '#17a2b8',
            self::Importante => '#ffc107',
            self::Critica    => '#dc3545',
        };
    }

    /**
     * Color del texto sobre ese fondo. El ámbar pide texto oscuro: en blanco
     * no se lee.
     */
    public function colorTexto(): string
    {
        return $this === self::Importante ? '#212529' : '#ffffff';
    }

    public function icono(): string
    {
        return match ($this) {
            self::Normal     => 'fas fa-info-circle',
            self::Importante => 'fas fa-star',
            self::Critica    => 'fas fa-exclamation-triangle',
        };
    }

    /**
     * Peso para ordenar: a mayor número, primero. Se usa en SQL con un CASE,
     * porque ordenar por el string daría un orden alfabético sin sentido.
     */
    public function peso(): int
    {
        return match ($this) {
            self::Critica    => 3,
            self::Importante => 2,
            self::Normal     => 1,
        };
    }

    /**
     * Fragmento SQL que traduce la columna a su peso, para el ORDER BY.
     */
    public static function ordenSql(): string
    {
        $casos = collect(self::cases())
            ->map(fn (self $caso) => sprintf("WHEN '%s' THEN %d", $caso->value, $caso->peso()))
            ->implode(' ');

        return "CASE importancia {$casos} ELSE 0 END";
    }

    /**
     * Para los selects del formulario: valor => etiqueta.
     *
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $caso) => [$caso->value => $caso->etiqueta()])
            ->all();
    }
}
