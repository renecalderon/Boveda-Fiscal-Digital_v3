@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Credenciales FIEL</h4>
                    <small class="text-muted">e.firma con la que el sistema consulta el portal del SAT</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Credenciales FIEL</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            @if (session('success'))
                <div class="alert alert-success alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                    <i class="fas fa-check-circle mr-1"></i>{{ session('success') }}
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                    <i class="fas fa-exclamation-triangle mr-1"></i>{{ session('error') }}
                </div>
            @endif

            {{-- Diagnóstico paso por paso de la última validación ejecutada. --}}
            @if (session('validacion'))
                @php($v = session('validacion'))
                <div class="card card-outline {{ $v['ok'] ? 'card-success' : 'card-danger' }}">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-clipboard-check mr-2"></i>Resultado de la validación
                            @if ($v['rfc']) <span class="text-muted">— {{ $v['rfc'] }}</span> @endif
                        </h3>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <tbody>
                                @foreach ($v['pasos'] as $paso)
                                    <tr>
                                        <td width="40" class="text-center">
                                            @if ($paso['ok'])
                                                <i class="fas fa-check-circle text-success"></i>
                                            @else
                                                <i class="fas fa-times-circle text-danger"></i>
                                            @endif
                                        </td>
                                        <td width="260"><strong>{{ $paso['nombre'] }}</strong></td>
                                        <td>{{ $paso['detalle'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (!empty($v['avisos']))
                        <div class="card-footer bg-white">
                            @foreach ($v['avisos'] as $aviso)
                                <div class="text-warning"><i class="fas fa-exclamation-triangle mr-1"></i>{{ $aviso }}</div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-key mr-2"></i>Credenciales cargadas</h3>
                    @can('credencial-fiel-create')
                        <span class="float-right">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="btn-cargar-fiel">
                                <i class="fas fa-upload"></i> Cargar FIEL
                            </button>
                        </span>
                    @endcan
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>RFC</th>
                                <th>Razón social</th>
                                <th>Vigencia</th>
                                <th>Última validación</th>
                                <th>Cargada por</th>
                                <th class="text-center">Activa</th>
                                <th width="260px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($credenciales as $c)
                                @php($estado = $c->estadoVigencia())
                                <tr>
                                    <td>
                                        <strong>{{ $c->rfc }}</strong>
                                        @unless ($c->empresa)
                                            <br><small class="text-warning"><i class="fas fa-exclamation-triangle"></i> sin empresa registrada</small>
                                        @endunless
                                    </td>
                                    <td>
                                        {{ $c->razon_social ?: optional($c->empresa)->razonsocial }}
                                        @if ($c->numero_certificado)
                                            <br><small class="text-muted">Serie {{ $c->numero_certificado }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($estado === 'revocada')
                                            <span class="badge badge-dark">Revocada</span>
                                        @elseif ($estado === 'vigente')
                                            <span class="badge badge-success">Vigente</span>
                                        @elseif ($estado === 'por-vencer')
                                            <span class="badge badge-warning">Por vencer</span>
                                        @elseif ($estado === 'aun-no-vigente')
                                            <span class="badge badge-info">Aún no vigente</span>
                                            <br><small class="text-muted">desde {{ $c->valido_desde->format('d/m/Y H:i') }}</small>
                                        @elseif ($estado === 'vencida')
                                            <span class="badge badge-danger">Vencida</span>
                                        @else
                                            <span class="badge badge-secondary">Sin validar</span>
                                        @endif
                                        @if ($c->valido_hasta)
                                            <br><small class="text-muted">
                                                hasta {{ $c->valido_hasta->format('d/m/Y') }}
                                                @if (!in_array($estado, ['vencida', 'revocada', 'aun-no-vigente'])) ({{ $c->diasParaVencer() }} días) @endif
                                            </small>
                                        @endif
                                        @if ($c->revocado_el)
                                            <br><small class="text-danger">revocada el {{ $c->revocado_el->format('d/m/Y H:i') }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($c->validado_at)
                                            @if ($c->validacion_sat)
                                                <span class="badge badge-success">SAT OK</span>
                                            @elseif ($c->validacion_sat === false)
                                                <span class="badge badge-danger">Falló en el SAT</span>
                                            @else
                                                <span class="badge badge-secondary">Sin probar SAT</span>
                                            @endif
                                            <br><small class="text-muted">{{ $c->validado_at->format('d/m/Y H:i') }}</small>
                                        @else
                                            <small class="text-muted">nunca</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($c->cargadaPor)
                                            {{ $c->cargadaPor->nombre_completo }}
                                            <br><small class="text-muted">{{ $c->cargadaPor->email }}</small>
                                        @else
                                            <small class="text-muted">—</small>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if ($c->activo)
                                            <i class="fas fa-check-circle text-success"></i>
                                        @else
                                            <i class="fas fa-minus-circle text-muted"></i>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @can('credencial-fiel-edit')
                                            <form method="POST" action="{{ route('credenciales-fiel.probar', $c->id) }}" class="d-inline form-probar">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-info" title="Vuelve a validar contra el SAT">
                                                    <i class="fas fa-plug"></i> Probar
                                                </button>
                                            </form>
                                            {{-- Validada contra el SAT y vigente: no hay nada que editar, así
                                                 que el botón no se dibuja. Reaparece solo si el certificado vence,
                                                 entra en sus últimos 30 días o la prueba deja de pasar. --}}
                                            @unless ($c->validacionCompleta())
                                                <button type="button" class="btn btn-sm btn-primary btn-editar-fiel"
                                                    data-id="{{ $c->id }}" data-rfc="{{ $c->rfc }}" data-activo="{{ $c->activo ? 1 : 0 }}">
                                                    Editar
                                                </button>
                                            @endunless
                                        @endcan
                                        @can('credencial-fiel-delete')
                                            <button type="button" class="btn btn-sm btn-danger btn-eliminar-fiel"
                                                data-url="{{ route('credenciales-fiel.destroy', $c->id) }}" data-rfc="{{ $c->rfc }}">
                                                Eliminar
                                            </button>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No hay credenciales cargadas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@canany(['credencial-fiel-create', 'credencial-fiel-edit'])
    <div class="modal fade" id="modal-fiel" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
        <div class="modal-dialog modal-lg" role="document">
            <form id="form-fiel" method="POST" action="" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_method" id="fiel-method" value="POST">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title" id="modal-fiel-titulo"><i class="fas fa-key mr-1"></i> Cargar FIEL</h4>
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                            </div>
                        @endif

                        <p class="text-muted" id="fiel-ayuda">
                            El RFC se toma del certificado, no hace falta escribirlo. La credencial sólo se
                            almacena si supera la validación.
                        </p>

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label>Certificado (.cer)</label>
                                <div class="custom-file">
                                    <input type="file" name="cer" id="fiel-cer" class="custom-file-input" accept=".cer">
                                    <label class="custom-file-label" for="fiel-cer">Selecciona el .cer</label>
                                </div>
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Llave privada (.key)</label>
                                <div class="custom-file">
                                    <input type="file" name="key" id="fiel-key" class="custom-file-input" accept=".key">
                                    <label class="custom-file-label" for="fiel-key">Selecciona el .key</label>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Contraseña de la llave privada</label>
                            <input type="password" name="password" id="fiel-password" class="form-control"
                                   autocomplete="new-password" placeholder="Contraseña de la e.firma">
                        </div>

                        <input type="hidden" name="probar_sat" value="0">
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="fiel-probar-sat" name="probar_sat" value="1" checked>
                            <label class="custom-control-label" for="fiel-probar-sat">
                                Probar la conexión con el SAT (recomendado)
                            </label>
                            <small class="form-text text-muted">
                                Abre sesión en el portal y ejecuta una consulta real. Tarda unos segundos.
                                Desactívalo sólo si el portal del SAT está caído: entonces se validan
                                únicamente los archivos y la contraseña.
                            </small>
                        </div>

                        <input type="hidden" name="activo" value="0">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="fiel-activo" name="activo" value="1" checked>
                            <label class="custom-control-label" for="fiel-activo">Credencial activa</label>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" id="btn-guardar-fiel">
                            <i class="fas fa-shield-alt mr-1"></i> Validar y guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endcanany

@can('credencial-fiel-delete')
    <div class="modal fade" id="modal-eliminar-fiel" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Confirmar eliminación</h4>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <p>¿Eliminar la credencial de <strong id="fiel-rfc-eliminar"></strong>?</p>
                    <p class="text-danger mb-0">
                        Se borran también el .cer y el .key del servidor. Para volver a usarla habrá que
                        subir los archivos otra vez.
                    </p>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                    <form id="form-eliminar-fiel" method="POST" action="">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-danger">Eliminar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endcan
@endsection

@section('scripts')
<script>
    $(function () {
        var storeUrl   = "{{ route('credenciales-fiel.index') }}";
        var updateBase = "{{ url('credenciales-fiel') }}"; // + /{id}

        // Nombre del archivo elegido en la etiqueta del input.
        $('.custom-file-input').on('change', function () {
            var nombre = this.files.length ? this.files[0].name : 'Selecciona el archivo';
            $(this).next('.custom-file-label').text(nombre);
        });

        $('#btn-cargar-fiel').on('click', function () {
            $('#form-fiel')[0].reset();
            $('.custom-file-label').each(function () { $(this).text($(this).attr('for') === 'fiel-cer' ? 'Selecciona el .cer' : 'Selecciona el .key'); });
            $('#fiel-method').val('POST');
            $('#form-fiel').attr('action', storeUrl);
            $('#modal-fiel-titulo').html('<i class="fas fa-key mr-1"></i> Cargar FIEL');
            $('#fiel-ayuda').text('El RFC se toma del certificado, no hace falta escribirlo. La credencial sólo se almacena si supera la validación.');
            $('#modal-fiel').modal('show');
        });

        $('.btn-editar-fiel').on('click', function () {
            var d = $(this).data();
            $('#form-fiel')[0].reset();
            $('.custom-file-label').each(function () { $(this).text($(this).attr('for') === 'fiel-cer' ? 'Selecciona el .cer' : 'Selecciona el .key'); });
            $('#fiel-method').val('PUT');
            $('#form-fiel').attr('action', updateBase + '/' + d.id);
            $('#fiel-activo').prop('checked', d.activo === 1);
            $('#modal-fiel-titulo').html('<i class="fas fa-key mr-1"></i> Editar credencial de ' + d.rfc);
            $('#fiel-ayuda').text('Deja los archivos vacíos para revalidar los que ya están en el servidor y cambiar sólo la contraseña. El certificado debe seguir siendo de ' + d.rfc + '.');
            $('#modal-fiel').modal('show');
        });

        $('.btn-eliminar-fiel').on('click', function () {
            $('#form-eliminar-fiel').attr('action', $(this).data('url'));
            $('#fiel-rfc-eliminar').text($(this).data('rfc'));
            $('#modal-eliminar-fiel').modal('show');
        });

        // La validación contra el SAT tarda: se bloquea el botón para no
        // disparar dos sesiones simultáneas en el portal.
        $('#form-fiel').on('submit', function () {
            $('#btn-guardar-fiel').prop('disabled', true)
                .html('<i class="fas fa-spinner fa-spin mr-1"></i> Validando con el SAT...');
        });
        $('.form-probar').on('submit', function () {
            $(this).find('button').prop('disabled', true)
                .html('<i class="fas fa-spinner fa-spin"></i> Probando...');
        });

        // Reabrir el modal si el servidor rechazó el formulario.
        @if ($errors->any() || session('reabrir_modal'))
            $('#modal-fiel').modal('show');
        @endif
    });
</script>
@endsection
