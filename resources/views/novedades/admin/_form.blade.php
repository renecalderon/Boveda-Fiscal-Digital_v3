{{-- Campos compartidos por alta y edición de una novedad. --}}
@csrf

<div class="row">
    <div class="col-md-8">
        <div class="form-group">
            <label for="titulo">Título <span class="text-danger">*</span></label>
            <input type="text" name="titulo" id="titulo" class="form-control @error('titulo') is-invalid @enderror"
                   value="{{ old('titulo', $novedad->titulo) }}" maxlength="255" required>
            @error('titulo')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="importancia">Importancia <span class="text-danger">*</span></label>
            <select name="importancia" id="importancia" class="form-control @error('importancia') is-invalid @enderror">
                @foreach ($importancias as $valor => $etiqueta)
                    <option value="{{ $valor }}"
                        @selected(old('importancia', $novedad->importancia?->value) === $valor)>
                        {{ $etiqueta }}
                    </option>
                @endforeach
            </select>
            @error('importancia')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
</div>

<div class="form-group">
    <label for="resumen">Resumen</label>
    <input type="text" name="resumen" id="resumen" class="form-control @error('resumen') is-invalid @enderror"
           value="{{ old('resumen', $novedad->resumen) }}" maxlength="500"
           placeholder="Una línea que explique de qué se trata. Aparece en el listado y arriba del contenido.">
    @error('resumen')<span class="invalid-feedback">{{ $message }}</span>@enderror
</div>

<div class="form-group">
    <label for="contenido">Contenido <span class="text-danger">*</span></label>
    <textarea name="contenido" id="contenido"
              class="form-control @error('contenido') is-invalid @enderror">{{ old('contenido', $novedad->contenido) }}</textarea>
    @error('contenido')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
    <small class="form-text text-muted">
        Puedes pegar capturas de pantalla directamente con Ctrl+V, o arrastrar imágenes al editor.
        Se aceptan PNG, JPG y WEBP de hasta {{ \App\Services\NovedadImagenes::maxKb() }} KB
        ({{ round(\App\Services\NovedadImagenes::maxKb() / 1024, 1) }} MB), que es el límite del servidor.
    </small>
</div>

<div class="row">
    <div class="col-md-3">
        <div class="form-group">
            <label for="modulo">Módulo</label>
            <input type="text" name="modulo" id="modulo" list="modulos-usados"
                   class="form-control @error('modulo') is-invalid @enderror"
                   value="{{ old('modulo', $novedad->modulo) }}" maxlength="100"
                   placeholder="Emitidas, Recibidas, Determinación de Impuestos…">
            <datalist id="modulos-usados">
                @foreach ($modulos as $modulo)
                    <option value="{{ $modulo }}"></option>
                @endforeach
            </datalist>
            @error('modulo')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-2">
        <div class="form-group">
            <label for="version">Versión</label>
            <input type="text" name="version" id="version" class="form-control @error('version') is-invalid @enderror"
                   value="{{ old('version', $novedad->version) }}" maxlength="30" placeholder="2.4">
            @error('version')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-3">
        <div class="form-group">
            <label for="fecha_inicio">Publicar desde <span class="text-danger">*</span></label>
            <input type="datetime-local" name="fecha_inicio" id="fecha_inicio"
                   class="form-control @error('fecha_inicio') is-invalid @enderror"
                   value="{{ old('fecha_inicio', optional($novedad->fecha_inicio)->format('Y-m-d\TH:i')) }}" required>
            @error('fecha_inicio')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-3">
        <div class="form-group">
            <label for="fecha_fin">Publicar hasta</label>
            <input type="datetime-local" name="fecha_fin" id="fecha_fin"
                   class="form-control @error('fecha_fin') is-invalid @enderror"
                   value="{{ old('fecha_fin', optional($novedad->fecha_fin)->format('Y-m-d\TH:i')) }}">
            @error('fecha_fin')<span class="invalid-feedback">{{ $message }}</span>@enderror
            <small class="form-text text-muted">Vacío: sin caducidad.</small>
        </div>
    </div>
    <div class="col-md-1">
        <div class="form-group">
            <label class="d-block">Activa</label>
            <div class="custom-control custom-switch custom-switch-off-danger custom-switch-on-success mt-2">
                <input type="hidden" name="activo" value="0">
                <input type="checkbox" class="custom-control-input" id="activo" name="activo" value="1"
                       {{ old('activo', $novedad->activo ?? true) ? 'checked' : '' }}>
                <label class="custom-control-label" for="activo"></label>
            </div>
        </div>
    </div>
</div>

<div class="card card-outline card-secondary collapsed-card">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-users"></i> ¿Quién la verá?
            <small class="text-muted ml-2">
                @if ($novedad->roles || $novedad->usuarios)
                    Segmentada
                @else
                    Todos los usuarios
                @endif
            </small>
        </h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-card-widget="collapse">
                <i class="fas fa-plus"></i>
            </button>
        </div>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            Si dejas ambos campos vacíos, la novedad se muestra a todos los usuarios.
        </p>
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label for="roles">Sólo estos perfiles</label>
                    <select name="roles[]" id="roles" class="form-control select2-novedades" multiple>
                        @foreach ($roles as $rol)
                            <option value="{{ $rol }}"
                                @selected(in_array($rol, old('roles', $novedad->roles ?? []), true))>
                                {{ $rol }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label for="usuarios">Sólo estos usuarios</label>
                    <select name="usuarios[]" id="usuarios" class="form-control select2-novedades" multiple>
                        @foreach ($usuarios as $usuario)
                            <option value="{{ $usuario->id }}"
                                @selected(in_array($usuario->id, old('usuarios', $novedad->usuarios ?? []), true))>
                                {{ trim($usuario->name . ' ' . $usuario->apellido_paterno) }} ({{ $usuario->email }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>
</div>
