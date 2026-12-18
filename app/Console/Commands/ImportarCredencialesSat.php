<?php

namespace App\Console\Commands;

use App\Models\SatCredential;
use Illuminate\Console\Command;

/**
 * Importa a la tabla sat_credentials (contraseña cifrada con Crypt) las
 * contraseñas de FIEL que hoy viven en texto plano en el .env del backend de
 * scraping (líneas "RFC = 'contraseña'"). Los archivos .cer/.key permanecen en
 * disco; aquí sólo se guarda el RFC + contraseña cifrada.
 *
 * Uso:
 *   php artisan sat:importar-credenciales --env=/ruta/al/backend/.env
 *   php artisan sat:importar-credenciales --env=... --cert-path=/ruta/certificados
 */
class ImportarCredencialesSat extends Command
{
    protected $signature = 'sat:importar-credenciales
                            {--env= : Ruta al archivo .env del backend con las líneas RFC=contraseña}
                            {--cert-path= : (Opcional) Directorio de los .cer/.key; se guarda por RFC}
                            {--overwrite : Sobrescribe la contraseña de credenciales ya existentes}';

    protected $description = 'Importa contraseñas de FIEL a sat_credentials cifrándolas con Laravel Crypt';

    public function handle(): int
    {
        $envPath = $this->option('env');
        if (!$envPath || !is_file($envPath)) {
            $this->error('Debes indicar un archivo válido con --env=/ruta/al/.env');
            return self::FAILURE;
        }

        $certPath = $this->option('cert-path');
        if ($certPath) {
            $certPath = rtrim($certPath, '/');
        }

        $lineas = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $creados = 0;
        $actualizados = 0;
        $omitidos = 0;

        foreach ($lineas as $linea) {
            $linea = trim($linea);
            // Ignorar comentarios y claves de configuración conocidas.
            if ($linea === '' || str_starts_with($linea, '#')) {
                continue;
            }
            if (preg_match('/^(MONGO_|RUTA_)/', $linea)) {
                continue;
            }

            // RFC = 'contraseña'  (RFC: 12-13 alfanuméricos, admite Ñ y &)
            if (!preg_match('/^([A-ZÑ&0-9]{12,13})\s*=\s*[\'"]?(.*?)[\'"]?$/u', $linea, $m)) {
                continue;
            }

            $rfc  = strtoupper($m[1]);
            $pass = $m[2];
            if ($pass === '') {
                $omitidos++;
                continue;
            }

            $cred = SatCredential::firstOrNew([
                'rfc' => $rfc,
                'tipo' => SatCredential::TIPO_FIEL,
            ]);
            $existe = $cred->exists;

            if ($existe && !$this->option('overwrite')) {
                $omitidos++;
                continue;
            }

            $cred->password = $pass; // se cifra por el cast 'encrypted'
            if ($certPath) {
                $cred->cer_path = $certPath . '/' . $rfc . '.cer';
                $cred->key_path = $certPath . '/' . $rfc . '.key';
            }
            if (!$existe) {
                $cred->activo = true;
            }
            $cred->save();

            $existe ? $actualizados++ : $creados++;
        }

        $this->info("Credenciales creadas: {$creados} · actualizadas: {$actualizados} · omitidas: {$omitidos}");
        $this->line('Las contraseñas se guardaron cifradas (APP_KEY). Revisa que APP_KEY no cambie o no podrán descifrarse.');

        return self::SUCCESS;
    }
}
