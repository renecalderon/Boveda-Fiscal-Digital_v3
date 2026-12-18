<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\SatCredential;
use Illuminate\Console\Command;
use PhpCfdi\Credentials\Credential;
use Throwable;

class ImportarCsdCancelaciones extends Command
{
    protected $signature = 'cancelaciones:importar-csd {rfc? : Importar sólo el RFC indicado}';

    protected $description = 'Registra en sat_credentials los CSD ya configurados para SW o Finkok';

    public function handle(): int
    {
        $rfcSolicitado = $this->argument('rfc');
        $empresas = Empresa::query()
            ->when($rfcSolicitado, fn ($query) => $query->where('rfc', strtoupper(trim($rfcSolicitado))))
            ->orderBy('rfc')
            ->get();

        $importados = 0;
        $omitidos = 0;
        $errores = 0;

        foreach ($empresas as $empresa) {
            $rfc = strtoupper(trim($empresa->rfc));
            $configuracion = $this->configuracionExistente($rfc);

            if (!$configuracion) {
                $omitidos++;
                continue;
            }

            try {
                $this->importar($rfc, $configuracion);
                $importados++;
                $this->line("{$rfc}: CSD registrado.");
            } catch (Throwable $e) {
                $errores++;
                $this->error("{$rfc}: {$e->getMessage()}");
            }
        }

        $this->info("CSD importados: {$importados}; sin configuración local: {$omitidos}; errores: {$errores}.");

        return $errores === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function configuracionExistente(string $rfc): ?array
    {
        foreach (['sw', 'finkok'] as $pac) {
            $override = config("{$pac}.credenciales.{$rfc}");

            if (is_array($override) && !empty($override['csd_path'])) {
                return array_merge(['key_path' => null, 'key_password' => null], $override);
            }

            $slug = preg_replace('/[^A-Z0-9]/', '_', $rfc);
            $prefijo = strtoupper($pac);
            $cer = env("{$prefijo}_{$slug}_CSD_PATH");
            $key = env("{$prefijo}_{$slug}_KEY_PATH");

            if ($cer && $key) {
                return [
                    'csd_path' => $cer,
                    'key_path' => $key,
                    'key_password' => env("{$prefijo}_{$slug}_KEY_PASSWORD"),
                ];
            }
        }

        return null;
    }

    private function importar(string $rfc, array $configuracion): void
    {
        $cerPath = $this->rutaAbsoluta($configuracion['csd_path']);
        $keyPath = $this->rutaAbsoluta($configuracion['key_path']);
        $password = (string) ($configuracion['key_password'] ?? '');
        $credencial = Credential::openFiles($cerPath, $keyPath, $password);

        if (!$credencial->isCsd()) {
            throw new \RuntimeException('El certificado configurado no es un CSD.');
        }

        if (strtoupper(trim($credencial->rfc())) !== $rfc) {
            throw new \RuntimeException('El certificado no corresponde al RFC de la empresa.');
        }

        if (!$credencial->certificate()->validOn()) {
            throw new \RuntimeException('El certificado está vencido o aún no entra en vigor.');
        }

        $certificado = $credencial->certificate();
        $serie = $certificado->serialNumber();
        $numero = $serie->bytesArePrintable() ? $serie->bytes() : $serie->hexadecimal();
        $zona = new \DateTimeZone(config('app.timezone'));

        $registro = SatCredential::firstOrNew([
            'rfc' => $rfc,
            'tipo' => SatCredential::TIPO_CSD,
            'numero_certificado' => $numero,
        ]);

        $registro->fill([
            'razon_social' => trim($credencial->legalName()),
            'password' => $password,
            'cer_path' => $cerPath,
            'key_path' => $keyPath,
            'valido_desde' => $certificado->validFromDateTime()->setTimezone($zona)->format('Y-m-d H:i:s'),
            'valido_hasta' => $certificado->validToDateTime()->setTimezone($zona)->format('Y-m-d H:i:s'),
            'revocado_el' => null,
            'activo' => true,
            'validado_at' => now(),
            'validacion_sat' => null,
            'validacion_mensaje' => 'Archivos, contraseña, RFC, tipo CSD y vigencia validados localmente durante la importación.',
            'cargada_por' => auth()->id(),
        ]);
        $registro->save();
    }

    private function rutaAbsoluta(string $ruta): string
    {
        return str_starts_with($ruta, '/') ? $ruta : base_path($ruta);
    }
}
