<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda las imágenes que el administrador pega o arrastra dentro del editor
 * de novedades.
 *
 * El archivo va al disco `public` de Laravel, con un nombre generado aquí:
 * nunca se conserva el que traía el archivo, que en un pegado del portapapeles
 * viene siendo "image.png" y en un ataque podría traer cualquier cosa.
 *
 * Requiere el enlace `public/storage` (php artisan storage:link).
 */
class NovedadImagenes
{
    public const CARPETA = 'novedades';

    /** Extensiones que se aceptan, en el orden en que se prefieren. */
    public const EXTENSIONES = ['png', 'jpg', 'jpeg', 'webp'];

    public const MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    /** 5 MB: una captura de pantalla holgada. */
    public const MAX_KB = 5120;

    /**
     * Tope real de subida: el menor entre el del módulo y el que admite PHP.
     *
     * Sin esto se anuncian 5 MB pero el servidor rechaza el archivo antes de
     * que Laravel lo vea —`upload_max_filesize` suele venir en 2M— y el
     * usuario sólo ve que "no pasa nada" al pegar una captura grande.
     */
    public static function maxKb(): int
    {
        $limitePhp = min(
            self::aKilobytes((string) ini_get('upload_max_filesize')),
            self::aKilobytes((string) ini_get('post_max_size'))
        );

        return $limitePhp > 0 ? min(self::MAX_KB, $limitePhp) : self::MAX_KB;
    }

    /**
     * Convierte un valor de php.ini ("2M", "8192K", "1G") a kilobytes.
     */
    private static function aKilobytes(string $valor): int
    {
        $valor = trim($valor);

        if ($valor === '') {
            return 0;
        }

        $numero = (int) $valor;

        return match (strtoupper(substr($valor, -1))) {
            'G'     => $numero * 1024 * 1024,
            'M'     => $numero * 1024,
            'K'     => $numero,
            default => (int) ($numero / 1024),
        };
    }

    /** Tope de dimensiones, para que no entre una imagen absurda. */
    public const MAX_ANCHO = 4000;
    public const MAX_ALTO  = 4000;

    /**
     * Reglas de validación del archivo. Viven aquí para que el controlador y
     * las pruebas usen exactamente las mismas.
     *
     * @return array<int, mixed>
     */
    public static function reglas(): array
    {
        return [
            'required',
            'file',
            'image',
            'mimes:' . implode(',', self::EXTENSIONES),
            'mimetypes:' . implode(',', self::MIMES),
            'max:' . self::maxKb(),
            'dimensions:max_width=' . self::MAX_ANCHO . ',max_height=' . self::MAX_ALTO,
        ];
    }

    /**
     * Almacena la imagen y devuelve la URL pública con la que el editor la
     * inserta en el contenido.
     *
     * @return array{ruta: string, url: string}
     */
    public function guardar(UploadedFile $imagen): array
    {
        $extension = strtolower($imagen->extension() ?: $imagen->getClientOriginalExtension());

        // extension() deduce del contenido, no del nombre; si aun así viene
        // algo raro, se normaliza en lugar de confiar en ello.
        if (!in_array($extension, self::EXTENSIONES, true)) {
            $extension = 'png';
        }

        $nombre = sprintf('%s-%s.%s', now()->format('Ymd-His'), Str::random(20), $extension);
        $ruta   = $imagen->storeAs(self::CARPETA, $nombre, 'public');

        return [
            'ruta' => $ruta,
            'url'  => $this->urlPublica($ruta),
        ];
    }

    /**
     * URL con la que el editor referencia la imagen dentro del contenido.
     *
     * Cuando el archivo lo sirve la propia aplicación se devuelve la ruta
     * relativa, no la absoluta: la URL queda guardada dentro del HTML de la
     * novedad, y una absoluta ata ese contenido al valor que tuviera APP_URL
     * al momento de subirla. Con la ruta relativa, la misma novedad funciona
     * en local, en producción y si mañana cambia el dominio.
     *
     * Si el disco es externo —S3, por ejemplo— la ruta relativa no serviría,
     * así que ahí se conserva la URL completa.
     */
    private function urlPublica(string $ruta): string
    {
        $url = Storage::disk('public')->url($ruta);

        $host    = parse_url($url, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if ($host !== null && $host !== $appHost) {
            return $url;
        }

        return parse_url($url, PHP_URL_PATH) ?: $url;
    }
}
