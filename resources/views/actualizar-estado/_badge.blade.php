@switch($status)
    @case('pending')
        <span class="badge badge-secondary"><i class="fas fa-clock mr-1"></i>En cola</span>
        @break
    @case('processing')
        <span class="badge badge-info"><i class="fas fa-spinner fa-spin mr-1"></i>Procesando</span>
        @break
    @case('normalizando')
        <span class="badge badge-info"><i class="fas fa-spinner fa-spin mr-1"></i>Normalizando</span>
        @break
    @case('completed')
        <span class="badge badge-success"><i class="fas fa-check mr-1"></i>Completado</span>
        @break
    @case('failed')
        <span class="badge badge-danger"><i class="fas fa-times mr-1"></i>Error</span>
        @break
    @default
        <span class="badge badge-light">{{ $status }}</span>
@endswitch
