@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
@endsection

@section('content')
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Administración de Documentos</h4>
                </div><!-- /.col -->
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Documentos</li>
                    </ol>
                </div><!-- /.col -->
            </div><!-- /.row -->
        </div><!-- /.container-fluid -->
    </div>
    <!-- /.content-header -->

    <div class="container-fluid">
        <div class="justify-content-center">
            @if (\Session::has('success'))
                <div class="alert alert-success">
                    <p>{{ \Session::get('success') }}</p>
                </div>
            @endif
            @if (\Session::has('error'))
                <div class="alert alert-danger">
                    <p>{{ \Session::get('error') }}</p>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    @can('documentacion-create')
                        <span class="float-right">
                            <a class="btn btn-block btn-outline-primary" href="{{ route('documentos.create') }}">
                                <i class="fas fa-plus"></i> Nuevo Documento
                            </a>
                        </span>
                    @endcan
                </div>
                
                <div class="card-body">
                    
                    <table id="lista" class="table table-sm table-hover text-sm">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Nombre</th>
                                <th>Descripción</th>
                                <th>Categorías Asignadas</th>
                                <th width="240px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($documentos as $documento)
                            <tr>
                                <td class="align-middle">{{ $documento->id }}</td>
                                <td class="align-middle">{{ $documento->nombre }}</td>
                                <td class="align-middle">{{ $documento->descripcion ?? 'N/A' }}</td>
                                <td class="align-middle">
                                    @php
                                        $categorias = $documento->categorias()->get();
                                    @endphp
                                    @if($categorias->count() > 0)
                                        @foreach($categorias as $categoria)
                                            <span class="badge badge-info">{{ $categoria->nombre }}</span> 
                                        @endforeach
                                        
                                    @else
                                        <span class="badge badge-warning">No asignado</span>
                                    @endif
                                </td>
                                <td class="align-middle text-right">
                                    <a class="btn btn-xs btn-info" href="{{ route('documentos.show', $documento) }}">
                                        <i class="fas fa-eye"></i> Ver
                                    </a>
                                    
                                    @can('documentacion-edit')
                                    <a class="btn btn-xs btn-primary" href="{{ route('documentos.edit', $documento) }}">
                                        <i class="fas fa-edit"></i> Editar
                                    </a>
                                    @endcan
                                    
                                    @can('documentacion-delete')
                                    <button type="button" class="btn btn-xs btn-danger" onclick="confirmarEliminar('{{ route('documentos.destroy', $documento) }}')">
                                        <i class="fas fa-trash"></i> Eliminar
                                    </button>
                                    @endcan
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="d-flex justify-content-left">
                        @if(isset($documentos) && method_exists($documentos, 'links'))
                            {{ $documentos->links() }}
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal de confirmación de eliminación -->
<div class="modal fade" id="modal-confirmar-eliminar">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Confirmar eliminación</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>¿Está seguro que desea eliminar este documento? Esta acción no se puede deshacer.</p>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                <form id="form-eliminar" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Eliminar</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    $(document).ready(function() {
        console.log('Inicializando scripts de la página de documentos');
        
        // Inicializar DataTables con opciones específicas
        $('#lista').DataTable({
            "paging": false,  // La paginación la maneja Laravel
            "lengthChange": false,
            "searching": true,
            "ordering": true,
            "info": true,
            "autoWidth": false,
            "responsive": true,
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Spanish.json"
            }
        });
        
        // Función para manejar la eliminación
        function confirmarEliminar(url) {
            $('#form-eliminar').attr('action', url);
            $('#modal-confirmar-eliminar').modal('show');
        }
        
        // Asignar la función al objeto window para que esté accesible globalmente
        window.confirmarEliminar = confirmarEliminar;
    });
</script>
@endsection
