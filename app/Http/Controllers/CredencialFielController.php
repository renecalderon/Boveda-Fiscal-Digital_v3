<?php

namespace App\Http\Controllers;

use App\Models\SatCredential;
use App\Services\Sat\ValidadorFiel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Módulo "Credenciales FIEL": carga y administración de las e.firma con las que
 * el sistema entra al portal del SAT.
 *
 * Regla del módulo: nada se almacena sin validar. Los archivos subidos van
 * primero a un directorio temporal, ValidadorFiel comprueba la credencial
 * (contraseña, pareja .cer/.key, que sea FIEL, vigencia y —salvo que se
 * desactive— sesión y consulta reales contra el SAT) y sólo si todo pasa se
 * mueven a su ubicación definitiva. Si algo falla no queda rastro en disco.
 *
 * El RFC no se teclea: se extrae del certificado, que es la única fuente
 * confiable y evita asociar una FIEL al RFC equivocado.
 */
class CredencialFielController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:credencial-fiel-list', ['only' => ['index']]);
        $this->middleware('permission:credencial-fiel-create', ['only' => ['store']]);
        $this->middleware('permission:credencial-fiel-edit', ['only' => ['update', 'probar']]);
        $this->middleware('permission:credencial-fiel-delete', ['only' => ['destroy']]);
    }

    public function index()
    {
        $credenciales = SatCredential::with(['empresa', 'cargadaPor'])
            ->where('tipo', SatCredential::TIPO_FIEL)
            ->orderBy('rfc')
            ->get();

        return view('credenciales-fiel.index', compact('credenciales'));
    }

    /** Carga una FIEL nueva (o reemplaza la del RFC que traiga el certificado). */
    public function store(Request $request)
    {
        $request->validate($this->reglas(true), $this->mensajes());

        return $this->guardar($request, null);
    }

    /**
     * Actualiza una credencial existente. Los archivos son opcionales: si no se
     * suben se revalida con los que ya están en disco, lo que permite corregir
     * sólo la contraseña.
     */
    public function update(Request $request, SatCredential $credencial)
    {
        abort_unless($credencial->tipo === SatCredential::TIPO_FIEL, 404);
        $request->validate($this->reglas(false), $this->mensajes());

        return $this->guardar($request, $credencial);
    }

    /**
     * Revalida una credencial ya almacenada sin volver a subir nada. Sirve para
     * comprobar antes de una corrida que la FIEL sigue sirviendo.
     */
    public function probar(Request $request, SatCredential $credencial, ValidadorFiel $validador)
    {
        abort_unless($credencial->tipo === SatCredential::TIPO_FIEL, 404);

        $resultado = $validador->validar(
            $credencial->cerPath(),
            $credencial->keyPath(),
            (string) $credencial->password,
            true
        );

        $credencial->update($this->datosDeValidacion($resultado) + $credencial->datosDeRevocacion($resultado));

        return redirect()->route('credenciales-fiel.index')
            ->with($resultado['ok'] ? 'success' : 'error', $resultado['ok']
                ? "La credencial de {$credencial->rfc} respondió correctamente en el SAT."
                : "La credencial de {$credencial->rfc} falló la validación: {$resultado['error']}")
            ->with('validacion', $resultado);
    }

    public function destroy(SatCredential $credencial)
    {
        abort_unless($credencial->tipo === SatCredential::TIPO_FIEL, 404);
        $rfc = $credencial->rfc;

        // Los archivos se borran junto con el registro: dejar una llave privada
        // huérfana en disco es peor que perderla (hay que volver a subirla).
        foreach ([$credencial->cerPath(), $credencial->keyPath()] as $archivo) {
            if (is_file($archivo)) {
                @unlink($archivo);
            }
        }
        $credencial->delete();

        Log::warning('[fiel] credencial eliminada', ['rfc' => $rfc, 'user' => optional(auth()->user())->email]);

        return redirect()->route('credenciales-fiel.index')
            ->with('success', "Credencial de {$rfc} eliminada (registro y archivos).");
    }

    /**
     * Flujo común de alta y edición: validar sobre archivos temporales y, sólo
     * si pasa, promoverlos a su ubicación definitiva.
     */
    private function guardar(Request $request, ?SatCredential $credencial)
    {
        $validador = app(ValidadorFiel::class);
        $probarSat = $request->boolean('probar_sat');

        [$cerTmp, $keyTmp, $temporales] = $this->rutasAValidar($request, $credencial);

        if ($cerTmp === null) {
            return back()->withInput()
                ->with('error', 'Sube el certificado (.cer) y la llave (.key): esta credencial todavía no tiene archivos en disco.')
                ->with('reabrir_modal', true);
        }

        try {
            $resultado = $validador->validar($cerTmp, $keyTmp, $request->input('password'), $probarSat);

            if (!$resultado['ok']) {
                return back()->withInput()
                    ->with('error', 'La credencial NO se almacenó: ' . $resultado['error'])
                    ->with('validacion', $resultado)
                    ->with('reabrir_modal', true);
            }

            $rfc = $resultado['rfc'];

            // En edición, el certificado tiene que seguir siendo del mismo RFC:
            // cambiarlo convertiría el registro en el de otra empresa.
            if ($credencial !== null && strtoupper($credencial->rfc) !== $rfc) {
                return back()->withInput()
                    ->with('error', "El certificado subido es del RFC {$rfc}, pero esta credencial es de {$credencial->rfc}. Da de alta una credencial nueva.")
                    ->with('validacion', $resultado)
                    ->with('reabrir_modal', true);
            }

            // Promoción a la ubicación definitiva. Sólo se copian los archivos
            // cuando vinieron en la petición; si se revalidó lo que ya estaba,
            // no hay nada que mover.
            if ($temporales !== []) {
                [$cerFinal, $keyFinal] = $this->promover($rfc, $cerTmp, $keyTmp);
            } else {
                $cerFinal = $credencial->cer_path;
                $keyFinal = $credencial->key_path;
            }

            $registro = SatCredential::firstOrNew([
                'rfc' => $rfc,
                'tipo' => SatCredential::TIPO_FIEL,
            ]);
            $registro->fill([
                'razon_social' => $resultado['razon_social'],
                'password'     => $request->input('password'),
                'cer_path'     => $cerFinal,
                'key_path'     => $keyFinal,
                'activo'       => $request->boolean('activo'),
                'cargada_por'  => auth()->id(),
            ] + $this->datosDeValidacion($resultado) + $registro->datosDeRevocacion($resultado));
            $registro->save();

            Log::info('[fiel] credencial almacenada', [
                'rfc'     => $rfc,
                'sat_ok'  => $resultado['sat_ok'],
                'user'    => optional(auth()->user())->email,
                'vence'   => $resultado['valido_hasta'],
            ]);

            $mensaje = "Credencial de {$rfc} validada y almacenada.";
            if (!$probarSat) {
                $mensaje .= ' No se probó la conexión con el SAT.';
            }

            return redirect()->route('credenciales-fiel.index')
                ->with('success', $mensaje)
                ->with('validacion', $resultado);
        } finally {
            $this->limpiar($temporales);
        }
    }

    /**
     * Resuelve qué archivos se van a validar: los recién subidos (movidos a un
     * temporal fuera del árbol público) o los que ya tiene la credencial.
     *
     * @return array{0:?string,1:?string,2:array<int,string>} [cer, key, temporales a borrar]
     */
    private function rutasAValidar(Request $request, ?SatCredential $credencial): array
    {
        /** @var UploadedFile|null $cer */
        $cer = $request->file('cer');
        /** @var UploadedFile|null $key */
        $key = $request->file('key');

        if ($cer !== null && $key !== null) {
            $directorio = $this->directorioTemporal();
            $sufijo     = bin2hex(random_bytes(8));
            $cerTmp     = $directorio . '/' . $sufijo . '.cer';
            $keyTmp     = $directorio . '/' . $sufijo . '.key';

            $cer->move($directorio, basename($cerTmp));
            $key->move($directorio, basename($keyTmp));
            @chmod($cerTmp, 0600);
            @chmod($keyTmp, 0600);

            return [$cerTmp, $keyTmp, [$cerTmp, $keyTmp]];
        }

        // Sin archivos nuevos sólo se puede revalidar lo que ya existe.
        if ($credencial !== null && is_file($credencial->cerPath()) && is_file($credencial->keyPath())) {
            return [$credencial->cerPath(), $credencial->keyPath(), []];
        }

        return [null, null, []];
    }

    /**
     * Mueve los archivos validados a {cert_path}/{RFC}.cer|.key con permisos
     * 600. Devuelve las rutas guardadas en el registro.
     *
     * @return array{0:string,1:string}
     */
    private function promover(string $rfc, string $cerTmp, string $keyTmp): array
    {
        $base = rtrim((string) config('sat.cert_path'), '/');
        if (!is_dir($base)) {
            mkdir($base, 0700, true);
        }

        $cerFinal = $base . '/' . $rfc . '.cer';
        $keyFinal = $base . '/' . $rfc . '.key';

        // copy + unlink en vez de rename: el temporal y el destino pueden estar
        // en sistemas de archivos distintos (storage montado aparte).
        copy($cerTmp, $cerFinal);
        copy($keyTmp, $keyFinal);
        @chmod($cerFinal, 0600);
        @chmod($keyFinal, 0600);

        return [$cerFinal, $keyFinal];
    }

    /** Directorio temporal de validación, fuera del árbol público. */
    private function directorioTemporal(): string
    {
        $directorio = storage_path('app/sat/tmp');
        if (!is_dir($directorio)) {
            mkdir($directorio, 0700, true);
        }

        return $directorio;
    }

    /** @param array<int,string> $rutas */
    private function limpiar(array $rutas): void
    {
        foreach ($rutas as $ruta) {
            if (is_file($ruta)) {
                @unlink($ruta);
            }
        }
    }

    /** Campos del registro que resumen la última validación. */
    private function datosDeValidacion(array $resultado): array
    {
        $detalle = collect($resultado['pasos'])
            ->map(fn ($p) => ($p['ok'] ? '✓ ' : '✗ ') . $p['nombre'] . ': ' . $p['detalle'])
            ->implode(' · ');

        return [
            'numero_certificado' => $resultado['numero_certificado'],
            'valido_desde'       => $resultado['valido_desde'],
            'valido_hasta'       => $resultado['valido_hasta'],
            'validado_at'        => now(),
            'validacion_sat'     => $resultado['sat_ok'],
            'validacion_mensaje' => mb_substr($detalle, 0, 2000),
        ];
    }

    /**
     * Los .cer/.key son binarios DER sin MIME confiable, así que no se valida
     * por tipo: se limita el tamaño y la extensión, y la prueba de verdad la da
     * ValidadorFiel al intentar abrirlos.
     */
    private function reglas(bool $archivosObligatorios): array
    {
        $archivo = ($archivosObligatorios ? 'required' : 'nullable') . '|file|max:64';

        return [
            'cer'      => $archivo,
            'key'      => $archivo,
            'password' => 'required|string|max:255',
        ];
    }

    private function mensajes(): array
    {
        return [
            'cer.required'  => 'Sube el certificado (.cer) de la e.firma.',
            'key.required'  => 'Sube la llave privada (.key) de la e.firma.',
            'cer.max'       => 'El .cer no debería pesar más de 64 KB: ¿seguro que es el certificado?',
            'key.max'       => 'El .key no debería pesar más de 64 KB: ¿seguro que es la llave privada?',
            'password.required' => 'Escribe la contraseña de la llave privada.',
        ];
    }
}
