@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <h4 class="m-0 text-dark">Determinación de Impuestos</h4>
            <small class="text-muted">RFC <strong>{{ $rfc }}</strong> — {{ $nombreMes }} {{ $ejercicio }}</small>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card card-primary card-outline">
                        <div class="card-body text-center py-5" id="calc-box"
                             data-url="{{ route('determinacion-impuestos.estado', ['calculo' => $calculo->id]) }}"
                             data-status="{{ $calculo->status }}">

                            <div id="calc-cargando">
                                <i class="fas fa-circle-notch fa-spin fa-3x text-primary mb-3"></i>
                                <h5 class="mb-2">Calculando la determinación…</h5>
                                <p class="text-muted mb-0">
                                    Se está procesando en segundo plano. En empresas con muchos comprobantes
                                    puede tardar un par de minutos. Esta pantalla se actualizará sola al terminar;
                                    puedes dejarla abierta o volver más tarde.
                                </p>
                            </div>

                            <div id="calc-error" class="d-none">
                                <i class="fas fa-exclamation-triangle fa-3x text-danger mb-3"></i>
                                <h5 class="mb-2">No se pudo completar el cálculo</h5>
                                <p class="text-muted" id="calc-error-msg">{{ $calculo->mensaje }}</p>
                                <button type="submit" form="calc-form" class="btn btn-primary">
                                    <i class="fas fa-redo mr-1"></i>Reintentar
                                </button>
                            </div>

                            {{-- Al terminar, se reenvía este formulario para mostrar el dashboard. --}}
                            <form id="calc-form" method="POST" action="{{ route('determinacion-impuestos.dashboard') }}">
                                @csrf
                                <input type="hidden" name="rfc" value="{{ $rfc }}">
                                <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
                                <input type="hidden" name="mes" value="{{ $mes }}">
                            </form>

                            <div class="mt-4">
                                <a href="{{ route('determinacion-impuestos.report') }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="fas fa-arrow-left mr-1"></i>Nueva consulta
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const box   = document.getElementById('calc-box');
    const url   = box.getAttribute('data-url');
    const form  = document.getElementById('calc-form');
    const cargando = document.getElementById('calc-cargando');
    const errorBox = document.getElementById('calc-error');

    function mostrarError(msg) {
        cargando.classList.add('d-none');
        errorBox.classList.remove('d-none');
        if (msg) document.getElementById('calc-error-msg').textContent = msg;
    }

    if (box.getAttribute('data-status') === 'failed') { mostrarError(); return; }

    const timer = setInterval(function () {
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.ok ? r.json() : Promise.reject(r.status))
            .then(function (d) {
                if (d.listo) { clearInterval(timer); form.submit(); }
                else if (d.status === 'failed') { clearInterval(timer); mostrarError(d.mensaje); }
            })
            .catch(function () { /* reintentar en el próximo tick */ });
    }, 4000);
});
</script>
@endsection
