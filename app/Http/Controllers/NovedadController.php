<?php

namespace App\Http\Controllers;

use App\Enums\ImportanciaNovedad;
use App\Http\Requests\GuardarNovedadRequest;
use App\Models\Novedad;
use App\Models\User;
use App\Services\NovedadesUsuario;
use App\Services\NovedadImagenes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

/**
 * Administración de las novedades del sistema.
 *
 * El consumo por parte del usuario final (popup, historial, campana) vive en
 * NovedadesUsuarioController y en el componente Livewire; aquí sólo está el
 * CRUD de quien publica.
 */
class NovedadController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth']);
        $this->middleware('permission:novedad-list', ['only' => ['index', 'show']]);
        $this->middleware('permission:novedad-create', ['only' => ['create', 'store', 'duplicar']]);
        $this->middleware('permission:novedad-edit', ['only' => ['edit', 'update', 'alternarActivo']]);
        $this->middleware('permission:novedad-delete', ['only' => ['destroy']]);
        // La carga de imágenes sirve al editor, así que basta con poder
        // escribir una novedad.
        $this->middleware('permission:novedad-create|novedad-edit', ['only' => ['subirImagen']]);
    }

    public function index(Request $request)
    {
        $novedades = Novedad::query()
            ->with(['createdBy:id,name,apellido_paterno'])
            ->withCount([
                'interacciones as vistas_count' => fn ($query) => $query->whereNotNull('visto_en'),
            ])
            ->when($request->filled('buscar'), function ($query) use ($request) {
                $termino = '%' . $request->input('buscar') . '%';
                $query->where(function ($busqueda) use ($termino) {
                    $busqueda->where('titulo', 'like', $termino)
                        ->orWhere('resumen', 'like', $termino);
                });
            })
            ->when($request->filled('modulo'), fn ($query) => $query->where('modulo', $request->input('modulo')))
            ->when($request->filled('importancia'), fn ($query) => $query->where('importancia', $request->input('importancia')))
            ->when($request->filled('estado'), function ($query) use ($request) {
                match ($request->input('estado')) {
                    'vigentes'    => $query->vigentes(),
                    'programadas' => $query->programadas(),
                    'vencidas'    => $query->vencidas(),
                    'inactivas'   => $query->inactivas(),
                    default       => null,
                };
            })
            ->ordenadas()
            ->paginate(15)
            ->appends($request->query());

        return view('novedades.admin.index', [
            'novedades'    => $novedades,
            'importancias' => ImportanciaNovedad::opciones(),
            'modulos'      => $this->modulosUsados(),
        ]);
    }

    public function create()
    {
        return view('novedades.admin.create', $this->datosFormulario(new Novedad([
            'importancia'  => ImportanciaNovedad::Normal->value,
            'activo'       => true,
            'fecha_inicio' => now(),
        ])));
    }

    public function store(GuardarNovedadRequest $request, NovedadesUsuario $novedades)
    {
        $datos = $request->datosNovedad();
        $datos['slug']       = Novedad::slugUnico($datos['titulo']);
        $datos['created_by'] = auth()->id();

        $novedad = Novedad::create($datos);

        $novedades->olvidarContador();

        Log::info('Novedad publicada', ['novedad' => $novedad->id, 'user' => auth()->id()]);

        return redirect()->route('novedades.admin.index')
            ->with('success', 'Novedad creada correctamente.');
    }

    public function show(Novedad $novedad)
    {
        $novedad->load(['createdBy', 'updatedBy']);

        return view('novedades.admin.show', compact('novedad'));
    }

    public function edit(Novedad $novedad)
    {
        return view('novedades.admin.edit', $this->datosFormulario($novedad));
    }

    public function update(GuardarNovedadRequest $request, Novedad $novedad, NovedadesUsuario $novedades)
    {
        $datos = $request->datosNovedad();
        $datos['updated_by'] = auth()->id();

        $novedad->update($datos);

        $novedades->olvidarContador();

        Log::info('Novedad actualizada', ['novedad' => $novedad->id, 'user' => auth()->id()]);

        return redirect()->route('novedades.admin.index')
            ->with('success', 'Novedad actualizada correctamente.');
    }

    /**
     * Publica o retira la novedad sin entrar al formulario.
     */
    public function alternarActivo(Novedad $novedad, NovedadesUsuario $novedades)
    {
        $novedad->update([
            'activo'     => !$novedad->activo,
            'updated_by' => auth()->id(),
        ]);

        $novedades->olvidarContador();

        Log::info('Novedad ' . ($novedad->activo ? 'activada' : 'desactivada'), [
            'novedad' => $novedad->id,
            'user'    => auth()->id(),
        ]);

        return back()->with('success', $novedad->activo
            ? 'La novedad quedó activa.'
            : 'La novedad quedó inactiva.');
    }

    /**
     * Copia una novedad como borrador inactivo, para partir de ella.
     */
    public function duplicar(Novedad $novedad)
    {
        $copia = $novedad->replicate(['slug', 'created_by', 'updated_by', 'created_at', 'updated_at']);
        $copia->titulo     = 'Copia de ' . $novedad->titulo;
        $copia->slug       = Novedad::slugUnico($copia->titulo);
        $copia->activo     = false;
        $copia->created_by = auth()->id();
        $copia->updated_by = null;
        $copia->save();

        return redirect()->route('novedades.admin.edit', $copia)
            ->with('success', 'Se creó una copia inactiva. Revísala y actívala cuando esté lista.');
    }

    public function destroy(Novedad $novedad, NovedadesUsuario $novedades)
    {
        $novedad->delete();

        $novedades->olvidarContador();

        Log::info('Novedad eliminada', ['novedad' => $novedad->id, 'user' => auth()->id()]);

        return redirect()->route('novedades.admin.index')
            ->with('success', 'Novedad eliminada.');
    }

    /**
     * Recibe la imagen que el editor pega o arrastra y devuelve su URL.
     *
     * Responde JSON porque quien llama es Summernote, no un formulario.
     */
    public function subirImagen(Request $request, NovedadImagenes $imagenes)
    {
        $request->validate(['imagen' => NovedadImagenes::reglas()]);

        $guardada = $imagenes->guardar($request->file('imagen'));

        Log::info('Imagen de novedad almacenada', [
            'ruta' => $guardada['ruta'],
            'user' => auth()->id(),
        ]);

        return response()->json($guardada);
    }

    /**
     * Datos comunes de alta y edición.
     *
     * @return array<string, mixed>
     */
    private function datosFormulario(Novedad $novedad): array
    {
        return [
            'novedad'      => $novedad,
            'importancias' => ImportanciaNovedad::opciones(),
            'modulos'      => $this->modulosUsados(),
            'roles'        => Role::orderBy('name')->pluck('name', 'name'),
            'usuarios'     => User::active()->orderBy('name')->get(['id', 'name', 'apellido_paterno', 'email']),
        ];
    }

    /**
     * Módulos ya capturados, para ofrecerlos como sugerencia sin obligar a un
     * catálogo: el listado de módulos difiere entre proyectos.
     *
     * @return array<int, string>
     */
    private function modulosUsados(): array
    {
        return Novedad::query()
            ->whereNotNull('modulo')
            ->distinct()
            ->orderBy('modulo')
            ->pluck('modulo')
            ->all();
    }
}
