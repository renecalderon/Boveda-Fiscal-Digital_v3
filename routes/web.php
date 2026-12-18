<?php

use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\MarcaController;
use App\Http\Controllers\UmaController;
use App\Http\Controllers\IsanTarifaController;
use App\Http\Controllers\SerieController;
use App\Http\Controllers\SerieTipoController;
use App\Http\Controllers\ConteoCfdiController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\SucursalController;
use App\Http\Controllers\ReporteSatVsErpController;
use App\Http\Controllers\ReporteEmitidosController;
use Illuminate\Support\Facades\Auth;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('inicio');
});

//Route::get('/factura', [FacturaController::class, 'index']);
#Route::get('/factura', [FacturaController::class, 'index'])->name('factura.index');
#Route::post('/factura', [FacturaController::class, 'store'])->name('factura.store');

// El registro público está deshabilitado: los usuarios los da de alta un administrador.
Auth::routes(['register' => false]);

Route::get('/usuarios/buscar', [App\Http\Controllers\UserController::class, 'buscar'])->name('usuarios.buscar');

Route::group(['middleware' => ['auth', 'active']], function() {
    Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
    Route::resource('users', UserController::class);
    Route::get('roles/{role}/usuarios-excel', [RoleController::class, 'exportUsers'])->name('roles.usuarios-excel');
    Route::resource('roles', RoleController::class);
    Route::resource('permissions', PermissionController::class);
    Route::resource('empresas', EmpresaController::class);
    Route::resource('marcas', MarcaController::class);
    Route::resource('umas', UmaController::class)->except(['create', 'edit', 'show']);
    Route::post('isan-tarifas/parse', [IsanTarifaController::class, 'parse'])->name('isan-tarifas.parse');
    Route::resource('isan-tarifas', IsanTarifaController::class)->except(['show']);
    Route::resource('serie-tipos', SerieTipoController::class)->except(['show', 'create', 'edit']);
    Route::resource('series', SerieController::class)->except(['show', 'create', 'edit']);
    Route::prefix('conteo-cfdi')->group(function () {
        Route::get('/',  [ConteoCfdiController::class, 'index'])->name('conteo-cfdi.index');
        Route::post('/', [ConteoCfdiController::class, 'generar'])->name('conteo-cfdi.generar');
    });
    Route::resource('sucursales', SucursalController::class);

    Route::get('/reporte/sat-erp', [ReporteSatVsErpController::class, 'index'])->name('reporte.sat-erp');
    Route::post('/reporte/sat-erp', [ReporteSatVsErpController::class, 'generar'])->name('reporte.sat-erp.generar');

    // Reportes Excel generados en segundo plano (periodos grandes)
    Route::prefix('reportes')->group(function () {
        Route::get('/', [\App\Http\Controllers\ReportesController::class, 'index'])->name('reportes.index');
        Route::get('{id}/download', [\App\Http\Controllers\ReportesController::class, 'download'])->name('reportes.download');
        Route::delete('{id}', [\App\Http\Controllers\ReportesController::class, 'destroy'])->name('reportes.destroy');
    });

    // Rutas del módulo Facturas Emitidas
    Route::prefix('emitidas')->group(function () {
        Route::get('report', [\App\Http\Controllers\EmitidasController::class, 'showReport'])->name('emitidas.report');
        Route::post('generate', [\App\Http\Controllers\EmitidasController::class, 'generateReport'])->name('emitidas.generate');
        Route::post('tabla', [\App\Http\Controllers\EmitidasController::class, 'viewTable'])->name('emitidas.tabla');
        Route::post('zip', [\App\Http\Controllers\EmitidasController::class, 'descargarZip'])->name('emitidas.zip');
        Route::get('consulta-cfdi', [\App\Http\Controllers\ConsultaCFDIController::class, 'index'])->name('emitidas.consulta-cfdi');
        Route::post('consulta-cfdi/buscar', [\App\Http\Controllers\ConsultaCFDIController::class, 'buscar'])->name('emitidas.consulta-cfdi.buscar');
        Route::get('consulta-cfdi/acuse/{rfc}/{uuid}/{tipo}', [\App\Http\Controllers\AcuseCancelacionController::class, 'descargar'])
            ->defaults('coleccion', 'emitidos')->middleware('permission:reporte-emitidas')->name('emitidas.acuse-cancelacion');
        Route::get('consulta-cfdi/info-sat/{rfc}/{uuid}', [\App\Http\Controllers\AcuseCancelacionController::class, 'info'])
            ->defaults('coleccion', 'emitidos')->middleware('permission:reporte-emitidas')->name('emitidas.info-sat');
    });

    // Rutas del módulo Facturas Recibidas
    Route::prefix('recibidas')->group(function () {
        Route::get('report', [\App\Http\Controllers\RecibidasController::class, 'showReport'])->name('recibidas.report');
        Route::post('generate', [\App\Http\Controllers\RecibidasController::class, 'generateReport'])->name('recibidas.generate');
        Route::post('tabla', [\App\Http\Controllers\RecibidasController::class, 'viewTable'])->name('recibidas.tabla');
        Route::post('zip', [\App\Http\Controllers\RecibidasController::class, 'descargarZip'])->name('recibidas.zip');
        Route::get('consulta-cfdi', [\App\Http\Controllers\ConsultaCFDIRecibidasController::class, 'index'])->name('recibidas.consulta-cfdi');
        Route::post('consulta-cfdi/buscar', [\App\Http\Controllers\ConsultaCFDIRecibidasController::class, 'buscar'])->name('recibidas.consulta-cfdi.buscar');
        Route::get('consulta-cfdi/acuse/{rfc}/{uuid}/{tipo}', [\App\Http\Controllers\AcuseCancelacionController::class, 'descargar'])
            ->defaults('coleccion', 'recibidos')->middleware('permission:reporte-recibidas')->name('recibidas.acuse-cancelacion');
        Route::get('consulta-cfdi/info-sat/{rfc}/{uuid}', [\App\Http\Controllers\AcuseCancelacionController::class, 'info'])
            ->defaults('coleccion', 'recibidos')->middleware('permission:reporte-recibidas')->name('recibidas.info-sat');
    });

    // Rutas del módulo Cancelaciones Recibidas (aceptación/rechazo vía PAC)
    Route::prefix('cancelaciones-recibidas')->group(function () {
        Route::get('/', [\App\Http\Controllers\CancelacionesRecibidasController::class, 'index'])->name('cancelaciones-recibidas.index');
        Route::get('acuse/{recibida}', [\App\Http\Controllers\CancelacionesRecibidasController::class, 'acuse'])->name('cancelaciones-recibidas.acuse');
    });

    Route::prefix('cancelaciones-cfdi')->name('cancelaciones-cfdi.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CancelacionesCfdiController::class, 'index'])->name('index');
        Route::get('panel', [\App\Http\Controllers\CancelacionesCfdiController::class, 'dashboard'])->name('dashboard');
        Route::get('solicitar', [\App\Http\Controllers\CancelacionesCfdiController::class, 'create'])->name('create');
        Route::get('masivas', [\App\Http\Controllers\CancelacionesCfdiController::class, 'createMassive'])->name('create-massive');
        Route::get('solicitudes/{solicitud}', [\App\Http\Controllers\CancelacionesCfdiController::class, 'show'])->name('show');
        Route::post('solicitudes/{solicitud}/consultar', [\App\Http\Controllers\CancelacionesCfdiController::class, 'consultar'])->name('consultar');
        Route::get('acuses/{acuse}', [\App\Http\Controllers\AcuseCancelacionCfdiController::class, 'show'])->name('acuses.show');
    });

    // Proxy para servir archivos PDF/XML desde Huawei OBS (aplica a emitidas y recibidas)
    Route::get('cfdi-proxy/{rfc}/{coleccion}/{year}/{month}/{filename}', [\App\Http\Controllers\ConsultaCFDIController::class, 'proxyFile'])->name('cfdi.proxy')->where('filename', '.+');

    // Red de documentos relacionados (reutilizable desde cualquier módulo)
    Route::post('cfdi/red-documentos', [\App\Http\Controllers\RedDocumentosController::class, 'buscar'])->name('cfdi.red-documentos');

    // Rutas del módulo Análisis de Ingresos
    Route::prefix('analisis-ingresos')->group(function () {
        Route::get('report',    [\App\Http\Controllers\AnalisisIngresosController::class, 'showReport'])->name('analisis-ingresos.report');
        Route::post('dashboard',[\App\Http\Controllers\AnalisisIngresosController::class, 'viewDashboard'])->name('analisis-ingresos.dashboard');
        Route::post('excel',    [\App\Http\Controllers\AnalisisIngresosController::class, 'generateExcel'])->name('analisis-ingresos.excel');
        Route::post('excel-categoria', [\App\Http\Controllers\AnalisisIngresosController::class, 'generateExcelCategoria'])->name('analisis-ingresos.excel-categoria');
        Route::post('detalle-categoria', [\App\Http\Controllers\AnalisisIngresosController::class, 'detalleCategoria'])->name('analisis-ingresos.detalle-categoria');
    });

    // Rutas del módulo Refacturaciones (sustitución tipoRelación 04)
    Route::prefix('refacturaciones-emitidas')->group(function () {
        Route::get('report',     [\App\Http\Controllers\RefacturacionesEmitidasController::class, 'showReport'])->name('refacturaciones-emitidas.report');
        Route::post('dashboard', [\App\Http\Controllers\RefacturacionesEmitidasController::class, 'viewDashboard'])->name('refacturaciones-emitidas.dashboard');
        Route::post('excel',     [\App\Http\Controllers\RefacturacionesEmitidasController::class, 'generateExcel'])->name('refacturaciones-emitidas.excel');
    });

    // Rutas del módulo Auditoría Preventiva Fiscal
    Route::prefix('analisis-fiscal')->group(function () {
        Route::get('report',           [\App\Http\Controllers\AnalisisFiscalController::class, 'showReport'])->name('analisis-fiscal.report');
        Route::post('dashboard',       [\App\Http\Controllers\AnalisisFiscalController::class, 'viewDashboard'])->name('analisis-fiscal.dashboard');
        Route::post('exportar-alertas',[\App\Http\Controllers\AnalisisFiscalController::class, 'exportarAlertas'])->name('analisis-fiscal.exportar-alertas');
    });

    // Rutas del módulo Determinación de Impuestos
    Route::prefix('determinacion-impuestos')->group(function () {
        Route::get('report',     [\App\Http\Controllers\DeterminacionImpuestosController::class, 'showReport'])->name('determinacion-impuestos.report');
        Route::post('dashboard', [\App\Http\Controllers\DeterminacionImpuestosController::class, 'viewDashboard'])->name('determinacion-impuestos.dashboard');
        Route::get('estado',     [\App\Http\Controllers\DeterminacionImpuestosController::class, 'estado'])->name('determinacion-impuestos.estado');
        Route::get('calculo/{calculo}', [\App\Http\Controllers\DeterminacionImpuestosController::class, 'verCalculo'])->name('determinacion-impuestos.calculo');
        Route::post('excel',     [\App\Http\Controllers\DeterminacionImpuestosController::class, 'generateExcel'])->name('determinacion-impuestos.excel');
        Route::post('pdf',       [\App\Http\Controllers\DeterminacionImpuestosController::class, 'generarPdf'])->name('determinacion-impuestos.pdf');
        Route::post('recalcular',[\App\Http\Controllers\DeterminacionImpuestosController::class, 'recalcular'])->name('determinacion-impuestos.recalcular');
        Route::post('detalle',   [\App\Http\Controllers\DeterminacionImpuestosController::class, 'enviarDetalle'])->name('determinacion-impuestos.detalle');
    });

    // Rutas del módulo Análisis de Retenciones
    Route::prefix('analisis-retenciones')->group(function () {
        Route::get('report',     [\App\Http\Controllers\AnalisisRetencionesController::class, 'showReport'])->name('analisis-retenciones.report');
        Route::post('dashboard', [\App\Http\Controllers\AnalisisRetencionesController::class, 'viewDashboard'])->name('analisis-retenciones.dashboard');
        Route::post('excel',     [\App\Http\Controllers\AnalisisRetencionesController::class, 'exportarExcel'])->name('analisis-retenciones.excel');
    });

    // Rutas del módulo Complementos de Pagos Emitidos
    Route::prefix('complementos-pagos-emitidas')->group(function () {
        Route::get('report',    [\App\Http\Controllers\ComplementosPagosEmitidasController::class, 'showReport'])->name('complementos-pagos-emitidas.report');
        Route::post('tabla',    [\App\Http\Controllers\ComplementosPagosEmitidasController::class, 'viewTable'])->name('complementos-pagos-emitidas.tabla');
        Route::post('generate', [\App\Http\Controllers\ComplementosPagosEmitidasController::class, 'generateReport'])->name('complementos-pagos-emitidas.generate');
    });

    // Rutas del módulo Complementos de Pagos Recibidos
    Route::prefix('complementos-pagos-recibidas')->group(function () {
        Route::get('report',    [\App\Http\Controllers\ComplementosPagosRecibidasController::class, 'showReport'])->name('complementos-pagos-recibidas.report');
        Route::post('tabla',    [\App\Http\Controllers\ComplementosPagosRecibidasController::class, 'viewTable'])->name('complementos-pagos-recibidas.tabla');
        Route::post('generate', [\App\Http\Controllers\ComplementosPagosRecibidasController::class, 'generateReport'])->name('complementos-pagos-recibidas.generate');
    });

    // Rutas del módulo Análisis PPD
    Route::prefix('analisis-ppd')->group(function () {
        Route::get('report',    [\App\Http\Controllers\AnalisisPPDController::class, 'showReport'])->name('analisis-ppd.report');
        Route::post('dashboard',[\App\Http\Controllers\AnalisisPPDController::class, 'viewDashboard'])->name('analisis-ppd.dashboard');
        Route::post('excel',    [\App\Http\Controllers\AnalisisPPDController::class, 'exportarExcel'])->name('analisis-ppd.excel');
    });

    // Rutas del módulo Análisis PUE Emitidas
    Route::prefix('analisis-pue')->group(function () {
        Route::get('report',    [\App\Http\Controllers\AnalisisPUEController::class, 'showReport'])->name('analisis-pue.report');
        Route::post('dashboard',[\App\Http\Controllers\AnalisisPUEController::class, 'viewDashboard'])->name('analisis-pue.dashboard');
        Route::post('excel',    [\App\Http\Controllers\AnalisisPUEController::class, 'exportarExcel'])->name('analisis-pue.excel');
    });

    // Rutas del módulo PPD Pendientes de Pago (multiempresa / corporativo)
    Route::prefix('ppd-pendientes')->group(function () {
        Route::get('report',    [\App\Http\Controllers\PpdPendientesController::class, 'showReport'])->name('ppd-pendientes.report');
        Route::post('dashboard',[\App\Http\Controllers\PpdPendientesController::class, 'viewDashboard'])->name('ppd-pendientes.dashboard');
        Route::post('excel',    [\App\Http\Controllers\PpdPendientesController::class, 'exportarExcel'])->name('ppd-pendientes.excel');
    });

    // Rutas del módulo PPD Pendientes de Cobro - Emitidas (multiempresa / corporativo)
    Route::prefix('ppd-pendientes-emitidas')->group(function () {
        Route::get('report',    [\App\Http\Controllers\PpdPendientesEmitidasController::class, 'showReport'])->name('ppd-pendientes-emitidas.report');
        Route::post('dashboard',[\App\Http\Controllers\PpdPendientesEmitidasController::class, 'viewDashboard'])->name('ppd-pendientes-emitidas.dashboard');
        Route::post('excel',    [\App\Http\Controllers\PpdPendientesEmitidasController::class, 'exportarExcel'])->name('ppd-pendientes-emitidas.excel');
    });

    // Rutas del módulo Retenciones Consolidadas (PUE + Complementos PPD)
    Route::prefix('retenciones-consolidado')->group(function () {
        Route::get('report',     [\App\Http\Controllers\ReporteRetencionesConsolidadoController::class, 'showReport'])->name('retenciones-consolidado.report');
        Route::post('dashboard', [\App\Http\Controllers\ReporteRetencionesConsolidadoController::class, 'viewDashboard'])->name('retenciones-consolidado.dashboard');
        Route::post('excel',     [\App\Http\Controllers\ReporteRetencionesConsolidadoController::class, 'exportarExcel'])->name('retenciones-consolidado.excel');
    });

    // Rutas del módulo Contabilidad Electrónica SAT
    Route::prefix('contabilidad-electronica')->group(function () {
        Route::get('report',    [\App\Http\Controllers\ContabilidadElectronicaController::class, 'showReport'])->name('contabilidad-electronica.report');
        Route::post('validar',  [\App\Http\Controllers\ContabilidadElectronicaController::class, 'validar'])->name('contabilidad-electronica.validar');
        Route::get('exportar',  [\App\Http\Controllers\ContabilidadElectronicaController::class, 'exportar'])->name('contabilidad-electronica.exportar');
    });

    // Rutas del módulo Conciliación SAT (XML vs Metadata)
    Route::prefix('conciliacion-sat')->group(function () {
        Route::get('report',     [\App\Http\Controllers\ConciliacionSatController::class, 'showReport'])->name('conciliacion-sat.report');
        Route::post('dashboard', [\App\Http\Controllers\ConciliacionSatController::class, 'viewDashboard'])->name('conciliacion-sat.dashboard');
    });

    // Rutas del módulo Actualizar estado (consulta al SAT y actualiza @estadosat)
    Route::prefix('actualizar-estado')->group(function () {
        Route::get('/',                  [\App\Http\Controllers\ActualizarEstadoController::class, 'index'])->name('actualizar-estado.index');
        Route::post('/',                 [\App\Http\Controllers\ActualizarEstadoController::class, 'procesar'])->name('actualizar-estado.procesar');
        Route::get('estado/{ejecucion}', [\App\Http\Controllers\ActualizarEstadoController::class, 'estado'])->name('actualizar-estado.estado');
    });

    // Rutas del módulo Notificaciones PLD (réplica local del buzón del SPPLD)
    Route::prefix('notificaciones-pld')->name('notificaciones-pld.')->controller(\App\Http\Controllers\NotificacionesPldController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('sincronizaciones', 'sincronizaciones')->name('sincronizaciones');
        Route::post('sincronizaciones', 'sincronizar')->name('sincronizar');
        Route::get('sincronizaciones/{sincronizacion}/estado', 'estado')->name('estado');
        Route::get('sincronizaciones/{sincronizacion}/evidencia', 'evidencia')->name('evidencia');
        Route::post('sincronizaciones/{sincronizacion}/aviso', 'reenviarAviso')->name('reenviar-aviso');
        Route::get('documentos/{documento}', 'descargar')->name('descargar');
        Route::get('{notificacion}', 'show')->whereNumber('notificacion')->name('show');
        Route::patch('{notificacion}/estado', 'actualizarEstado')->whereNumber('notificacion')->name('actualizar-estado');
    });

    // Rutas del módulo Credenciales FIEL (carga y validación de la e.firma)
    Route::prefix('credenciales-fiel')->name('credenciales-fiel.')->group(function () {
        Route::get('/',                          [\App\Http\Controllers\CredencialFielController::class, 'index'])->name('index');
        Route::post('/',                         [\App\Http\Controllers\CredencialFielController::class, 'store'])->name('store');
        Route::put('{credencial}',               [\App\Http\Controllers\CredencialFielController::class, 'update'])->name('update');
        Route::post('{credencial}/probar',       [\App\Http\Controllers\CredencialFielController::class, 'probar'])->name('probar');
        Route::delete('{credencial}',            [\App\Http\Controllers\CredencialFielController::class, 'destroy'])->name('destroy');
    });

    // Novedades del sistema. El historial es para cualquier usuario
    // autenticado; la administración va detrás de sus propios permisos.
    Route::get('novedades', [\App\Http\Controllers\NovedadesUsuarioController::class, 'index'])
        ->name('novedades.index');
    Route::get('novedades/{novedad}', [\App\Http\Controllers\NovedadesUsuarioController::class, 'show'])
        ->name('novedades.show');

    Route::prefix('admin/novedades')->name('novedades.admin.')->group(function () {
        Route::get('/',        [\App\Http\Controllers\NovedadController::class, 'index'])->name('index');
        Route::get('/crear',   [\App\Http\Controllers\NovedadController::class, 'create'])->name('create');
        Route::post('/',       [\App\Http\Controllers\NovedadController::class, 'store'])->name('store');
        // La carga de imágenes del editor va antes de /{novedad} para que
        // "imagen" no se tome como el identificador de una novedad.
        Route::post('/imagen', [\App\Http\Controllers\NovedadController::class, 'subirImagen'])->name('imagen');
        Route::get('/{novedad}',          [\App\Http\Controllers\NovedadController::class, 'show'])->name('show');
        Route::get('/{novedad}/editar',   [\App\Http\Controllers\NovedadController::class, 'edit'])->name('edit');
        Route::put('/{novedad}',          [\App\Http\Controllers\NovedadController::class, 'update'])->name('update');
        Route::patch('/{novedad}/activo', [\App\Http\Controllers\NovedadController::class, 'alternarActivo'])->name('activo');
        Route::post('/{novedad}/duplicar',[\App\Http\Controllers\NovedadController::class, 'duplicar'])->name('duplicar');
        Route::delete('/{novedad}',       [\App\Http\Controllers\NovedadController::class, 'destroy'])->name('destroy');
    });

    // Rutas del módulo Asistente CFDI (IA)
    Route::prefix('asistente')->group(function () {
        Route::get('chat',         [\App\Http\Controllers\ChatAsistenteController::class, 'index'])->name('asistente.chat');
        Route::post('chat',        [\App\Http\Controllers\ChatAsistenteController::class, 'chat'])->name('asistente.chat.enviar');
        Route::post('chat/limpiar',[\App\Http\Controllers\ChatAsistenteController::class, 'limpiar'])->name('asistente.chat.limpiar');
    });

    // Rutas del módulo Análisis de Nómina
    Route::prefix('analisis-nomina')->group(function () {
        Route::get('report',     [\App\Http\Controllers\AnalisisNominaController::class, 'showReport'])->name('analisis-nomina.report');
        Route::post('tabla',     [\App\Http\Controllers\AnalisisNominaController::class, 'viewTabla'])->name('analisis-nomina.tabla');
        Route::get('api',        [\App\Http\Controllers\AnalisisNominaController::class, 'apiTabla'])->name('analisis-nomina.api');
        Route::post('dashboard', [\App\Http\Controllers\AnalisisNominaController::class, 'viewDashboard'])->name('analisis-nomina.dashboard');
        Route::post('excel',     [\App\Http\Controllers\AnalisisNominaController::class, 'exportarExcel'])->name('analisis-nomina.excel');
        Route::post('zip',       [\App\Http\Controllers\AnalisisNominaController::class, 'descargarZip'])->name('analisis-nomina.zip');
    });

    Route::prefix('declaraciones-sat')->name('declaraciones-sat.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DeclaracionController::class, 'index'])->name('index');
        Route::get('datos', [\App\Http\Controllers\DeclaracionController::class, 'datos'])->name('datos');
        Route::get('dashboard', [\App\Http\Controllers\DeclaracionDashboardController::class, 'dashboard'])->name('dashboard');
        Route::get('matriz', [\App\Http\Controllers\DeclaracionDashboardController::class, 'matriz'])->name('matriz');
        Route::get('analisis', [\App\Http\Controllers\DeclaracionDashboardController::class, 'analisis'])->name('analisis');
        Route::get('comparativos', [\App\Http\Controllers\DeclaracionDashboardController::class, 'comparativos'])->name('comparativos');
        Route::get('consulta', [\App\Http\Controllers\DeclaracionDashboardController::class, 'consulta'])->name('consulta');
        Route::get('cargar', [\App\Http\Controllers\DeclaracionCargaController::class, 'create'])->name('create');
        Route::post('cargar', [\App\Http\Controllers\DeclaracionCargaController::class, 'store'])->name('store');
        Route::get('exportar', [\App\Http\Controllers\DeclaracionController::class, 'exportar'])->name('exportar');
        Route::put('{declaracion}/conceptos/{indice}', [\App\Http\Controllers\DeclaracionController::class, 'corregirConcepto'])->name('conceptos.corregir');
        Route::post('{declaracion}/validar', [\App\Http\Controllers\DeclaracionController::class, 'validar'])->name('validar');
        Route::get('{declaracion}', [\App\Http\Controllers\DeclaracionController::class, 'show'])->name('show');
        Route::get('{declaracion}/documentos/{documento}', [\App\Http\Controllers\DeclaracionDocumentoController::class, 'ver'])->name('documentos.ver');
        Route::get('{declaracion}/documentos/{documento}/descargar', [\App\Http\Controllers\DeclaracionDocumentoController::class, 'descargar'])->name('documentos.descargar');
    });

});
