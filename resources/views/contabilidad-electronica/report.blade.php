@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Validación de Contabilidad Electrónica SAT</h4>
                    <small class="text-muted">Análisis y validación de Catálogo de Cuentas y Balanza de Comprobación (Anexo 24)</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Contabilidad Electrónica</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-8">

                    {{-- Errores de validación --}}
                    @if($errors->any())
                        <div class="alert alert-danger alert-dismissible">
                            <button type="button" class="close" data-dismiss="alert">&times;</button>
                            <h5><i class="icon fas fa-ban"></i> Error al procesar los archivos</h5>
                            <ul class="mb-0">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="card card-teal card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-file-contract mr-2"></i>Cargar Archivos XML
                            </h3>
                        </div>
                        <div class="card-body">
                            <form id="form-validar" action="{{ route('contabilidad-electronica.validar') }}"
                                  method="POST" enctype="multipart/form-data">
                                @csrf

                                {{-- Catálogo de cuentas --}}
                                <div class="form-group">
                                    <label for="catalogo">
                                        <i class="fas fa-list-ol text-teal mr-1"></i>
                                        Catálogo de Cuentas <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-file-code"></i></span>
                                        </div>
                                        <div class="custom-file">
                                            <input type="file" class="custom-file-input" id="catalogo"
                                                   name="catalogo" accept=".xml,.txt" required>
                                            <label class="custom-file-label" for="catalogo">
                                                Seleccionar archivo XML del catálogo...
                                            </label>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">
                                        Archivo XML generado por su sistema contable conforme al Anexo 24.
                                        Ejemplo: <code>RFC_CT_AAAAMM.xml</code>
                                    </small>
                                </div>

                                {{-- Balanza actual --}}
                                <div class="form-group">
                                    <label for="balanza">
                                        <i class="fas fa-balance-scale text-teal mr-1"></i>
                                        Balanza de Comprobación (periodo actual) <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-file-code"></i></span>
                                        </div>
                                        <div class="custom-file">
                                            <input type="file" class="custom-file-input" id="balanza"
                                                   name="balanza" accept=".xml,.txt" required>
                                            <label class="custom-file-label" for="balanza">
                                                Seleccionar archivo XML de la balanza actual...
                                            </label>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">
                                        Balanza del periodo a validar. Ejemplo: <code>RFC_BN_AAAAMM.xml</code>
                                    </small>
                                </div>

                                {{-- Balanza anterior (requerida para validaciones de continuidad) --}}
                                <div class="form-group">
                                    <label for="balanza_anterior">
                                        <i class="fas fa-history text-teal mr-1"></i>
                                        Balanza del Periodo Anterior <span class="text-danger">*</span>
                                        <span class="badge badge-info ml-1">Continuidad</span>
                                    </label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-file-code"></i></span>
                                        </div>
                                        <div class="custom-file">
                                            <input type="file" class="custom-file-input" id="balanza_anterior"
                                                   name="balanza_anterior" accept=".xml,.txt" required>
                                            <label class="custom-file-label" for="balanza_anterior">
                                                Seleccionar archivo XML de la balanza anterior...
                                            </label>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">
                                        <strong>Obligatorio para validaciones de continuidad.</strong>
                                        Valida que SaldoFin del mes anterior = SaldoIni del mes actual,
                                        detecta cuentas eliminadas con saldo y nuevas cuentas con saldo inicial incorrecto.
                                        Ejemplo: <code>RFC_BN_AAAAMM.xml</code> del mes inmediato anterior.
                                    </small>
                                </div>

                            </form>
                        </div>
                        <div class="card-footer text-right">
                            <button type="submit" form="form-validar" class="btn btn-warning">
                                <i class="fas fa-search-dollar mr-1"></i>Validar Contabilidad
                            </button>
                        </div>
                    </div>

                    {{-- Panel informativo de validaciones --}}
                    <div class="card card-outline card-secondary">
                        <div class="card-header py-2">
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>¿Qué valida este módulo?</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-borderless mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th width="10" class="pl-3"></th>
                                        <th>Validación</th>
                                        <th>Detalle</th>
                                        <th width="90" class="text-center">Códigos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="table-danger">
                                        <td class="pl-3"><i class="fas fa-circle text-danger"></i></td>
                                        <td><strong>Estructura XML (Anexo 24)</strong></td>
                                        <td class="text-muted small">RFC, versión 1.3, TipoEnvio N/C/F, atributos obligatorios, coherencia de periodos</td>
                                        <td class="text-center"><code class="small">EXT-001..006</code></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-3"><i class="fas fa-circle text-danger"></i></td>
                                        <td><strong>Integridad contable aritmética</strong></td>
                                        <td class="text-muted small">SumaDebe = SumaHaber · SaldoFin = SaldoIni ± movs (según naturaleza D/A)</td>
                                        <td class="text-center"><code class="small">CONT-001..002</code></td>
                                    </tr>
                                    <tr class="table-light">
                                        <td class="pl-3"><i class="fas fa-circle text-danger"></i></td>
                                        <td><strong>Catálogo de cuentas</strong></td>
                                        <td class="text-muted small">Cuentas en balanza sin catálogo, CodAgrup faltante, SubCtaDe inválido, nivel incorrecto, Natur inválida</td>
                                        <td class="text-center"><code class="small">CAT-001..005</code></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-3"><i class="fas fa-circle text-warning"></i></td>
                                        <td><strong>Naturaleza de cuentas</strong></td>
                                        <td class="text-muted small">Saldo contrario a la naturaleza D/A, cuentas de activo con saldo acreedor, pasivo con saldo deudor</td>
                                        <td class="text-center"><code class="small">NAT-001..003</code></td>
                                    </tr>
                                    <tr class="table-light">
                                        <td class="pl-3"><i class="fas fa-circle text-warning"></i></td>
                                        <td><strong>Variaciones de saldo</strong></td>
                                        <td class="text-muted small">Variaciones &gt;200% intra-periodo, liquidaciones totales, variaciones &gt;200% inter-periodo</td>
                                        <td class="text-center"><code class="small">VAR-001..003</code></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-3"><i class="fas fa-circle text-danger"></i></td>
                                        <td><strong>Riesgos fiscales</strong></td>
                                        <td class="text-muted small">IVA trasladado/acreditable sin movimiento, ISR provisional, ingresos cero, saldos estancados, IVA acreditable &gt;&gt; trasladado</td>
                                        <td class="text-center"><code class="small">RISC-001..006</code></td>
                                    </tr>
                                    <tr class="table-light">
                                        <td class="pl-3"><i class="fas fa-circle text-teal"></i></td>
                                        <td>
                                            <strong>Continuidad de periodos</strong>
                                            <span class="badge badge-teal ml-1">Con balanza anterior</span>
                                        </td>
                                        <td class="text-muted small">SaldoFin periodo anterior = SaldoIni actual · detecta rupturas de continuidad por cuenta</td>
                                        <td class="text-center"><code class="small">CONT-003</code></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-3"><i class="fas fa-circle text-teal"></i></td>
                                        <td>
                                            <strong>Consistencia histórica</strong>
                                            <span class="badge badge-teal ml-1">Con balanza anterior</span>
                                        </td>
                                        <td class="text-muted small">Cuentas con saldo que desaparecen, cuentas nuevas con SaldoIni ≠ 0</td>
                                        <td class="text-center"><code class="small">CAT-006..007</code></td>
                                    </tr>
                                </tbody>
                            </table>
                            <div class="p-2 bg-light border-top">
                                <small class="text-muted">
                                    <i class="fas fa-circle text-danger mr-1"></i> Crítico &nbsp;
                                    <i class="fas fa-circle text-warning mr-1"></i> Medio &nbsp;
                                    <i class="fas fa-circle text-teal mr-1"></i> Informativo
                                </small>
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
    // Actualizar label de custom file input
    document.querySelectorAll('.custom-file-input').forEach(input => {
        input.addEventListener('change', function () {
            const label = this.nextElementSibling;
            label.textContent = this.files[0] ? this.files[0].name : 'Seleccionar archivo...';
        });
    });
</script>
@endsection
