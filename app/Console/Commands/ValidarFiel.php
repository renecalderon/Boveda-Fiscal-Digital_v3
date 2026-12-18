<?php

namespace App\Console\Commands;

use App\Models\SatCredential;
use App\Services\Sat\ValidadorFiel;
use Illuminate\Console\Command;

/**
 * Valida una FIEL desde la terminal, con el mismo servicio que usa el módulo
 * "Credenciales FIEL". Dos modos:
 *
 *   - Sobre una credencial ya almacenada, por RFC (usa sus archivos y su
 *     contraseña cifrada). Con --guardar actualiza el resultado en el registro.
 *   - Sobre archivos sueltos, antes de cargarlos, con --cer/--key/--password.
 *
 *   php artisan sat:validar-fiel ACA090512JI4
 *   php artisan sat:validar-fiel --cer=/ruta/x.cer --key=/ruta/x.key --password=secreto
 *   php artisan sat:validar-fiel --todas --sin-sat
 */
class ValidarFiel extends Command
{
    protected $signature = 'sat:validar-fiel
                            {rfc? : RFC de una credencial ya almacenada}
                            {--todas : Valida todas las credenciales activas}
                            {--cer= : Ruta al .cer (para validar archivos sueltos)}
                            {--key= : Ruta al .key}
                            {--password= : Contraseña de la llave privada}
                            {--sin-sat : Omite la prueba en vivo contra el portal del SAT}
                            {--guardar : Escribe el resultado en la credencial almacenada}';

    protected $description = 'Valida una e.firma (vigencia, contraseña y consulta real al SAT) sin almacenarla';

    public function handle(ValidadorFiel $validador): int
    {
        $probarSat = !$this->option('sin-sat');

        // Modo archivos sueltos.
        if ($this->option('cer') || $this->option('key')) {
            if (!$this->option('cer') || !$this->option('key') || $this->option('password') === null) {
                $this->error('Con --cer y --key hay que indicar también --password.');

                return self::FAILURE;
            }

            $r = $validador->validar($this->option('cer'), $this->option('key'), (string) $this->option('password'), $probarSat);
            $this->reportar('(archivos)', $r);

            return $r['ok'] ? self::SUCCESS : self::FAILURE;
        }

        $credenciales = $this->credenciales();
        if ($credenciales->isEmpty()) {
            $this->error('No hay credenciales que validar. Indica un RFC, usa --todas, o pasa --cer/--key/--password.');

            return self::FAILURE;
        }

        $fallas = 0;
        foreach ($credenciales as $credencial) {
            $r = $validador->validar(
                $credencial->cerPath(),
                $credencial->keyPath(),
                (string) $credencial->password,
                $probarSat
            );

            $this->reportar($credencial->rfc, $r);

            if ($this->option('guardar')) {
                $credencial->update([
                    'numero_certificado' => $r['numero_certificado'],
                    'valido_desde'       => $r['valido_desde'],
                    'valido_hasta'       => $r['valido_hasta'],
                    'validado_at'        => now(),
                    'validacion_sat'     => $r['sat_ok'],
                    'validacion_mensaje' => mb_substr(collect($r['pasos'])
                        ->map(fn ($p) => ($p['ok'] ? '✓ ' : '✗ ') . $p['nombre'] . ': ' . $p['detalle'])
                        ->implode(' · '), 0, 2000),
                ] + $credencial->datosDeRevocacion($r));
            }

            $fallas += $r['ok'] ? 0 : 1;
        }

        return $fallas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function credenciales()
    {
        if ($this->option('todas')) {
            return SatCredential::where('tipo', SatCredential::TIPO_FIEL)
                ->where('activo', true)
                ->orderBy('rfc')
                ->get();
        }

        $rfc = $this->argument('rfc');

        return $rfc
            ? SatCredential::where('rfc', strtoupper(trim($rfc)))
                ->where('tipo', SatCredential::TIPO_FIEL)
                ->get()
            : collect();
    }

    private function reportar(string $etiqueta, array $r): void
    {
        $this->newLine();
        $this->line("<options=bold>{$etiqueta}</>" . ($r['rfc'] && $r['rfc'] !== $etiqueta ? " (certificado: {$r['rfc']})" : ''));

        foreach ($r['pasos'] as $paso) {
            $marca = $paso['ok'] ? '<fg=green>✓</>' : '<fg=red>✗</>';
            $this->line("  {$marca} {$paso['nombre']}: {$paso['detalle']}");
        }

        foreach ($r['avisos'] as $aviso) {
            $this->line("  <fg=yellow>!</> {$aviso}");
        }

        if ($r['ok']) {
            $this->info('  VÁLIDA' . ($r['sat_probado'] ? ' (incluida la prueba contra el SAT)' : ' (sin probar el SAT)'));
        } else {
            $this->error('  NO VÁLIDA: ' . $r['error']);
        }
    }
}
