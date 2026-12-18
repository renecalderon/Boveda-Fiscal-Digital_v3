{{-- Campos de la tarifa ISAN. Espera $valores (arreglo con las llaves del modelo
     y `tramos`). Se envuelve en un <form> por cada página que lo incluye. --}}
@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<input type="hidden" name="archivo_pdf" value="{{ old('archivo_pdf', $valores['archivo_pdf'] ?? '') }}">

<div class="row">
    <div class="col-md-3 form-group">
        <label class="control-label">Año:</label>
        <input type="number" name="anio" min="2000" max="2100" placeholder="2026"
            class="form-control" value="{{ old('anio', $valores['anio'] ?? '') }}">
    </div>
    <div class="col-md-3 form-group">
        <label class="control-label">Exención total (Art. 8 fr. II, 1er párrafo):</label>
        <input type="number" step="0.01" min="0" name="exencion_total" placeholder="356934.05"
            class="form-control" value="{{ old('exencion_total', $valores['exencion_total'] ?? '') }}">
    </div>
    <div class="col-md-3 form-group">
        <label class="control-label">Reducción 50% desde (2º párrafo):</label>
        <input type="number" step="0.01" min="0" name="reduccion50_desde" placeholder="356934.06"
            class="form-control" value="{{ old('reduccion50_desde', $valores['reduccion50_desde'] ?? '') }}">
    </div>
    <div class="col-md-3 form-group">
        <label class="control-label">Reducción 50% hasta:</label>
        <input type="number" step="0.01" min="0" name="reduccion50_hasta" placeholder="452116.48"
            class="form-control" value="{{ old('reduccion50_hasta', $valores['reduccion50_hasta'] ?? '') }}">
    </div>
</div>
<div class="row">
    <div class="col-md-3 form-group">
        <label class="control-label">Tasa reducción 50%:</label>
        <input type="number" step="0.0001" min="0" max="1" name="tasa_reduccion50"
            class="form-control" value="{{ old('tasa_reduccion50', $valores['tasa_reduccion50'] ?? '0.5') }}">
    </div>
    <div class="col-md-3 form-group">
        <label class="control-label">Límite reducción 7% (autos de lujo):</label>
        <input type="number" step="0.01" min="0" name="limite_reduccion7" placeholder="1060189.93"
            class="form-control" value="{{ old('limite_reduccion7', $valores['limite_reduccion7'] ?? '') }}">
    </div>
    <div class="col-md-3 form-group">
        <label class="control-label">Tasa reducción 7%:</label>
        <input type="number" step="0.0001" min="0" max="1" name="tasa_reduccion7"
            class="form-control" value="{{ old('tasa_reduccion7', $valores['tasa_reduccion7'] ?? '0.07') }}">
    </div>
</div>

<hr>
<h6 class="text-muted">Tarifa — tramos (tasa como fracción: 2% = 0.02). Deja el límite superior vacío en el último tramo (“En adelante”).</h6>
<div class="table-responsive">
    <table class="table table-sm table-bordered">
        <thead>
            <tr>
                <th style="width:40px">#</th>
                <th>Límite inferior</th>
                <th>Límite superior</th>
                <th>Cuota fija</th>
                <th>Tasa (fracción)</th>
            </tr>
        </thead>
        <tbody>
            @php $tramos = old('tramos', $valores['tramos'] ?? []); $rv = $resaltarVacios ?? false;
                 $marca = fn($v) => ($rv && ($v === '' || $v === null)) ? ' is-invalid' : ''; @endphp
            @foreach ($tramos as $i => $tr)
                <tr>
                    <td class="text-center align-middle">{{ $i + 1 }}</td>
                    <td><input type="number" step="0.01" min="0" name="tramos[{{ $i }}][limite_inferior]"
                            class="form-control form-control-sm{{ $marca($tr['limite_inferior'] ?? '') }}" value="{{ $tr['limite_inferior'] ?? '' }}"></td>
                    <td><input type="number" step="0.01" min="0" name="tramos[{{ $i }}][limite_superior]"
                            class="form-control form-control-sm" placeholder="(vacío = En adelante)"
                            value="{{ $tr['limite_superior'] ?? '' }}"></td>
                    <td><input type="number" step="0.01" min="0" name="tramos[{{ $i }}][cuota_fija]"
                            class="form-control form-control-sm{{ $marca($tr['cuota_fija'] ?? '') }}" value="{{ $tr['cuota_fija'] ?? '' }}"></td>
                    <td><input type="number" step="0.0001" min="0" max="1" name="tramos[{{ $i }}][tasa]"
                            class="form-control form-control-sm{{ $marca($tr['tasa'] ?? '') }}" value="{{ $tr['tasa'] ?? '' }}"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
