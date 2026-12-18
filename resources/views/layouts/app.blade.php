<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ env('APP_NAME') }}</title>
    <link rel="icon" href="{{ asset('adminlte/dist/img/logo.png') }}"
        type="image/x-icon">

    {{-- <!-- Scripts -->
    <script src="{{ asset('js/app.js') }}" defer></script> --}}

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/fontawesome-free/css/all.min.css') }}">
    <!-- Select2 -->
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css') }}">
    <!-- Toastr -->
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/toastr/toastr.min.css') }}">

    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/overlayScrollbars/css/OverlayScrollbars.min.cs') }}s">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{ asset('adminlte/dist/css/adminlte.min.css') }}">

    <style>
        /* Modal más grande */
        .modal-custom {
            max-width: 90%;
            min-height: 80vh; /* 80% del viewport height */
        }

        /* Asegurar que el diálogo modal ocupe toda la altura */
        .modal-content {
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        /* El cuerpo del modal debe ser flexible para crecer */
        .modal-body {
            flex: 1;
            overflow: auto; /* Para contenido que exceda la altura */
        }

        /* Iframe dentro del modal */
        .modal-body iframe {
            width: 100%;
            height: 100%;
            min-height: 80vh; /* Opcional: altura mínima */
            border: none; /* Opcional: quitar borde del iframe */
        }

    </style>

    {{-- Feature CSS --}}
    @yield('features')

    {{-- CSS propio de la vista (@section('styles')) --}}
    @yield('styles')
    @livewireStyles
</head>

<body class="hold-transition sidebar-mini layout-fixed layout-navbar-fixed layout-footer-fixed sidebar-collapse">
    <div class="wrapper">
        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand navbar-white navbar-light">
            <!-- Left navbar links -->
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
                </li>
                {{-- <li class="nav-item d-none d-sm-inline-block">
                    <a href="https://wa.link/a8o9ut" class="nav-link">Contacto</a>
                </li> --}}
            </ul>

            <!-- SEARCH FORM -->
            {{-- <form class="form-inline ml-3">
            <div class="input-group input-group-sm">
                <input class="form-control form-control-navbar" type="search" placeholder="Search" aria-label="Search">
                <div class="input-group-append">
                    <button class="btn btn-navbar" type="submit">
                    <i class="fas fa-search"></i>
                    </button>
                </div>
            </div>
        </form> --}}

            <!-- Right navbar links -->
            <ul class="navbar-nav ml-auto">
                @auth
                    {{-- Novedades sin ver. El contador va cacheado por usuario. --}}
                    @livewire('novedades-campana')
                @endauth
                <!-- Messages Dropdown Menu -->
                <ul class="navbar-nav dropdown ml-auto">
                    <!-- Authentication Links -->
                    @guest
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                        </li>
                        {{-- @if (Route::has('register'))
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('register') }}">{{ __('Register') }}</a>
                            </li>
                        @endif --}}
                    @else
                        <li class="nav-item dropdown">
                            <a id="navbarDropdown" class="nav-link dropdown-toggle" href="#" role="button"
                                data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" v-pre>
                                {{ Auth::user()->name }} <span class="caret"></span>
                            </a>

                            <div class="dropdown-menu dropdown-menu-right" aria-labelledby="navbarDropdown">
                                <a class="dropdown-item" href="{{ route('novedades.index') }}">
                                    <i class="far fa-bell mr-1"></i> {{ __('Qué hay de nuevo') }}
                                </a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="{{ route('logout') }}"
                                    onclick="event.preventDefault();
                                        document.getElementById('logout-form').submit();">
                                    {{ __('Salir') }}
                                </a>

                                <form id="logout-form" action="{{ route('logout') }}" method="POST"
                                    style="display: none;">
                                    @csrf
                                </form>
                            </div>
                        </li>
                    @endguest
                </ul>
            </ul>
        </nav>
        <!-- /.navbar -->

        <!-- Main Sidebar Container -->
        <aside class="main-sidebar sidebar-dark-primary elevation-4">
            <!-- Brand Logo -->
            <a href="" class="brand-link">
                <img src="{{ asset('adminlte/dist/img/logo.png') }}" alt="Logo"
                    class="brand-image">
                <span class="brand-text font-weight-light"><b>{{ config('app.name') }}</b></span>
            </a>
            <!-- Sidebar -->
            <div class="sidebar">
                <!-- Sidebar Menu -->
                <nav class="mt-2">
                    <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu"
                        data-accordion="false">

                        <li class="nav-item">
                            <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">
                                <i class="fas fa-home nav-icon"></i>
                                <p>Inicio</p>
                            </a>
                        </li>

                        @canany(['empresa-list','marca-list','uma-list','isan-tarifa-list','serie-list','serie-tipo-list','conteo-cfdi','sucursal-list','role-list','user-list','conciliacion-sat','actualizar-estado','credencial-fiel-list','novedad-list'])
                            <li class="nav-item has-treeview">
                                <a href="#" class="nav-link">
                                    <i class="fas fa-cogs nav-icon"></i>
                                    <p>Administración <i class="right fas fa-angle-left"></i></p>
                                </a>
                                <ul class="nav nav-treeview">
                                    @can('empresa-list')
                                        <li class="nav-item">
                                            <a href="{{ route('empresas.index') }}" class="nav-link {{ request()->routeIs('empresas.*') ? 'active' : '' }}">
                                                <i class="fas fa-building nav-icon text-info"></i>
                                                <p>Empresas</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('marca-list')
                                        <li class="nav-item">
                                            <a href="{{ route('marcas.index') }}" class="nav-link {{ request()->routeIs('marcas.*') ? 'active' : '' }}">
                                                <i class="fas fa-car nav-icon  text-info"></i>
                                                <p>Marcas</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('uma-list')
                                        <li class="nav-item">
                                            <a href="{{ route('umas.index') }}" class="nav-link {{ request()->routeIs('umas.*') ? 'active' : '' }}">
                                                <i class="fas fa-coins nav-icon text-info"></i>
                                                <p>UMAs</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('isan-tarifa-list')
                                        <li class="nav-item">
                                            <a href="{{ route('isan-tarifas.index') }}" class="nav-link {{ request()->routeIs('isan-tarifas.*') ? 'active' : '' }}">
                                                <i class="fas fa-percentage nav-icon text-info"></i>
                                                <p>Tarifa ISAN</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('serie-list')
                                        <li class="nav-item">
                                            <a href="{{ route('series.index') }}" class="nav-link {{ request()->routeIs('series.*') ? 'active' : '' }}">
                                                <i class="fas fa-hashtag nav-icon text-info"></i>
                                                <p>Series</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('serie-tipo-list')
                                        <li class="nav-item">
                                            <a href="{{ route('serie-tipos.index') }}" class="nav-link {{ request()->routeIs('serie-tipos.*') ? 'active' : '' }}">
                                                <i class="fas fa-tags nav-icon text-info"></i>
                                                <p>Tipos de serie</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('conteo-cfdi')
                                        <li class="nav-item">
                                            <a href="{{ route('conteo-cfdi.index') }}" class="nav-link {{ request()->routeIs('conteo-cfdi.*') ? 'active' : '' }}">
                                                <i class="fas fa-file-invoice nav-icon text-info"></i>
                                                <p>Conteo de CFDIs</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('sucursal-list')
                                        <li class="nav-item">
                                            <a href="{{ route('sucursales.index') }}" class="nav-link {{ request()->routeIs('sucursales.*') ? 'active' : '' }}">
                                                <i class="fas fa-sitemap nav-icon text-info"></i>
                                                <p>Sucursales</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('role-list')
                                        <li class="nav-item">
                                            <a href="{{ route('roles.index') }}" class="nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}">
                                                <i class="fas fa-project-diagram nav-icon text-info"></i>
                                                <p>Roles</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('user-list')
                                        <li class="nav-item">
                                            <a href="{{ route('users.index') }}" class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                                                <i class="fas fa-user-shield nav-icon text-info"></i>
                                                <p>Usuarios</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('conciliacion-sat')
                                        <li class="nav-item">
                                            <a href="{{ route('conciliacion-sat.report') }}" class="nav-link {{ request()->routeIs('conciliacion-sat.*') ? 'active' : '' }}">
                                                <i class="fas fa-balance-scale nav-icon text-info"></i>
                                                <p>Conciliación SAT</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('actualizar-estado')
                                        <li class="nav-item">
                                            <a href="{{ route('actualizar-estado.index') }}" class="nav-link {{ request()->routeIs('actualizar-estado.*') ? 'active' : '' }}">
                                                <i class="fas fa-sync-alt nav-icon text-info"></i>
                                                <p>Actualizar estado</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('credencial-fiel-list')
                                        <li class="nav-item">
                                            <a href="{{ route('credenciales-fiel.index') }}" class="nav-link {{ request()->routeIs('credenciales-fiel.*') ? 'active' : '' }}">
                                                <i class="fas fa-key nav-icon text-info"></i>
                                                <p>Credenciales FIEL</p>
                                            </a>
                                        </li>
                                    @endcan
                                    {{-- Novedades del sistema: publicación de avisos y mejoras --}}
                                    @can('novedad-list')
                                        <li class="nav-item">
                                            <a href="{{ route('novedades.admin.index') }}" class="nav-link {{ request()->routeIs('novedades.admin.*') ? 'active' : '' }}">
                                                <i class="fas fa-bullhorn nav-icon text-info"></i>
                                                <p>Novedades</p>
                                            </a>
                                        </li>
                                    @endcan
                                </ul>
                            </li>
                        @endcanany

                        @canany(['user-list','reporte-sat-erp','reporte-emitidas','complementos-pagos-emitidas','analisis-ppd','analisis-pue','analisis-ingresos','analisis-nomina','refacturaciones-emitidas','ppd-pendientes-emitidas'])
                            <li class="nav-item has-treeview">
                                <a href="#" class="nav-link">
                                    <i class="fas fa-file-upload nav-icon"></i>
                                    <p>Emitidas <i class="right fas fa-angle-left"></i></p>
                                </a>
                                <ul class="nav nav-treeview">
                                    @can('reporte-sat-erp')
                                        <li class="nav-item">
                                            <a href="{{ route('reporte.sat-erp') }}" class="nav-link {{ request()->routeIs('reporte.sat-erp') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-balance-scale text-info"></i>
                                                <p>Reporte SAT vs ERP</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('reporte-emitidas')
                                        <li class="nav-item">
                                            <a href="{{ route('emitidas.report') }}" class="nav-link {{ request()->routeIs('emitidas.report', 'emitidas.generate', 'emitidas.tabla') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-file-alt text-info"></i>
                                                <p>Reporte Emitidas</p>
                                            </a>
                                        </li>
                                        <li class="nav-item">
                                            <a href="{{ route('emitidas.consulta-cfdi') }}" class="nav-link {{ request()->routeIs('emitidas.consulta-cfdi') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-search text-info"></i>
                                                <p>Consulta de CFDI</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('complementos-pagos-emitidas')
                                        <li class="nav-item">
                                            <a href="{{ route('complementos-pagos-emitidas.report') }}" class="nav-link {{ request()->routeIs('complementos-pagos-emitidas.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-money-check-alt text-info"></i>
                                                <p>Comp. de Pagos</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('analisis-ppd')
                                        <li class="nav-item">
                                            <a href="{{ route('analisis-ppd.report') }}" class="nav-link {{ request()->routeIs('analisis-ppd.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-search-dollar text-info"></i>
                                                <p>Análisis PPD</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('analisis-pue')
                                        <li class="nav-item">
                                            <a href="{{ route('analisis-pue.report') }}" class="nav-link {{ request()->routeIs('analisis-pue.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-hand-holding-usd text-teal"></i>
                                                <p>Análisis PUE</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('analisis-ingresos')
                                        <li class="nav-item">
                                            <a href="{{ route('analisis-ingresos.report') }}" class="nav-link {{ request()->routeIs('analisis-ingresos.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-chart-line text-info"></i>
                                                <p>Análisis de Ingresos</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('analisis-nomina')
                                        <li class="nav-item">
                                            <a href="{{ route('analisis-nomina.report') }}" class="nav-link {{ request()->routeIs('analisis-nomina.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-file-invoice-dollar text-success"></i>
                                                <p>Análisis de Nómina</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('refacturaciones-emitidas')
                                        <li class="nav-item">
                                            <a href="{{ route('refacturaciones-emitidas.report') }}" class="nav-link {{ request()->routeIs('refacturaciones-emitidas.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-sync-alt text-danger"></i>
                                                <p>Refacturaciones</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('ppd-pendientes-emitidas')
                                        <li class="nav-item">
                                            <a href="{{ route('ppd-pendientes-emitidas.report') }}" class="nav-link {{ request()->routeIs('ppd-pendientes-emitidas.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-exclamation-triangle text-warning"></i>
                                                <p>PPD Pendientes Corp.</p>
                                            </a>
                                        </li>
                                    @endcan
                                </ul>
                            </li>
                        @endcanany

                        @canany(['reporte-recibidas','analisis-retenciones','retenciones-consolidado','complementos-pagos-recibidas','analisis-ppd','ppd-pendientes','cancelaciones-recibidas'])
                            <li class="nav-item has-treeview">
                                <a href="#" class="nav-link">
                                    <i class="fas fa-file-download nav-icon"></i>
                                    <p>Recibidas <i class="right fas fa-angle-left"></i></p>
                                </a>
                                <ul class="nav nav-treeview">
                                    <li class="nav-item">
                                        <a href="{{ route('recibidas.report') }}" class="nav-link {{ request()->routeIs('recibidas.report', 'recibidas.generate', 'recibidas.tabla') ? 'active' : '' }}">
                                            <i class="nav-icon fas fa-file-alt text-info"></i>
                                            <p>Reporte Recibidas</p>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="{{ route('recibidas.consulta-cfdi') }}" class="nav-link {{ request()->routeIs('recibidas.consulta-cfdi') ? 'active' : '' }}">
                                            <i class="nav-icon fas fa-search text-info"></i>
                                            <p>Consulta de CFDI</p>
                                        </a>
                                    </li>
                                    @can('cancelaciones-recibidas')
                                        <li class="nav-item">
                                            <a href="{{ route('cancelaciones-recibidas.index') }}" class="nav-link {{ request()->routeIs('cancelaciones-recibidas.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-ban text-warning"></i>
                                                <p>Cancelaciones Recibidas</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('analisis-retenciones')
                                        <li class="nav-item">
                                            <a href="{{ route('analisis-retenciones.report') }}" class="nav-link {{ request()->routeIs('analisis-retenciones.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-percentage text-info"></i>
                                                <p>Análisis de Retenciones</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('retenciones-consolidado')
                                        <li class="nav-item">
                                            <a href="{{ route('retenciones-consolidado.report') }}" class="nav-link {{ request()->routeIs('retenciones-consolidado.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-layer-group text-info"></i>
                                                <p>Retenciones Consolidadas</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('complementos-pagos-recibidas')
                                        <li class="nav-item">
                                            <a href="{{ route('complementos-pagos-recibidas.report') }}" class="nav-link {{ request()->routeIs('complementos-pagos-recibidas.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-money-check-alt text-info"></i>
                                                <p>Comp. de Pagos</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('analisis-ppd')
                                        <li class="nav-item">
                                            <a href="{{ route('analisis-ppd.report') }}" class="nav-link {{ request()->routeIs('analisis-ppd.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-search-dollar text-info"></i>
                                                <p>Análisis PPD</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('ppd-pendientes')
                                        <li class="nav-item">
                                            <a href="{{ route('ppd-pendientes.report') }}" class="nav-link {{ request()->routeIs('ppd-pendientes.*') ? 'active' : '' }}">
                                                <i class="nav-icon fas fa-exclamation-triangle text-warning"></i>
                                                <p>PPD Pendientes Corp.</p>
                                            </a>
                                        </li>
                                    @endcan
                                </ul>
                            </li>
                        @endcanany

                        @can('analisis-fiscal')
                            <li class="nav-item">
                                <a href="{{ route('analisis-fiscal.report') }}" class="nav-link {{ request()->routeIs('analisis-fiscal.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-shield-alt"></i>
                                    <p>Auditoría Preventiva</p>
                                </a>
                            </li>
                        @endcan

                        @can('determinacion-impuestos')
                            <li class="nav-item">
                                <a href="{{ route('determinacion-impuestos.report') }}" class="nav-link {{ request()->routeIs('determinacion-impuestos.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-balance-scale"></i>
                                    <p>Determinación de Impuestos</p>
                                </a>
                            </li>
                        @endcan

                        @can('contabilidad-electronica')
                            <li class="nav-item">
                                <a href="{{ route('contabilidad-electronica.report') }}" class="nav-link {{ request()->routeIs('contabilidad-electronica.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-file-contract"></i>
                                    <p>Contabilidad Electrónica</p>
                                </a>
                            </li>
                        @endcan

                        @can('declaraciones-sat-ver')
                            <li class="nav-item has-treeview {{ request()->routeIs('declaraciones-sat.*') ? 'menu-open' : '' }}">
                                <a href="{{ route('declaraciones-sat.dashboard') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-file-signature"></i>
                                    <p>Declaraciones SAT<i class="right fas fa-angle-left"></i></p>
                                </a>
                                <ul class="nav nav-treeview">
                                    <li class="nav-item"><a href="{{ route('declaraciones-sat.dashboard') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.dashboard') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Dashboard</p></a></li>
                                    <li class="nav-item"><a href="{{ route('declaraciones-sat.matriz') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.matriz') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Matriz documental</p></a></li>
                                    <li class="nav-item"><a href="{{ route('declaraciones-sat.index') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.index') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Declaraciones</p></a></li>
                                    <li class="nav-item"><a href="{{ route('declaraciones-sat.analisis') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.analisis') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Análisis por empresa</p></a></li>
                                    <li class="nav-item"><a href="{{ route('declaraciones-sat.comparativos') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.comparativos') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Comparativos</p></a></li>
                                    <li class="nav-item"><a href="{{ route('declaraciones-sat.consulta') }}" class="nav-link {{ request()->routeIs('declaraciones-sat.consulta') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Consulta histórica</p></a></li>
                                </ul>
                            </li>
                        @endcan

                        @can('pld-notificaciones-ver')
                            @php
                                $pldNuevas = \App\Models\PldNotificacion::where('estado_revision', 'nueva')
                                    ->whereIn('empresa_id', app(\App\Services\EmpresaAccesoService::class)->empresaIds(auth()->user()))
                                    ->count();
                            @endphp
                            <li class="nav-item">
                                <a href="{{ route('notificaciones-pld.index') }}" class="nav-link {{ request()->routeIs('notificaciones-pld.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-envelope-open-text"></i>
                                    <p>
                                        Notificaciones PLD
                                        @if ($pldNuevas > 0)
                                            <span class="right badge badge-danger" title="Notificaciones nuevas (sin revisar)">{{ $pldNuevas }}</span>
                                        @endif
                                    </p>
                                </a>
                            </li>
                        @endcan

                        @canany(['cancelaciones-consultar', 'cancelaciones-recibidas', 'cancelaciones-solicitar', 'cancelaciones-masivas'])
                            <li class="nav-item">
                                <a href="{{ auth()->user()->can('cancelaciones-consultar') ? route('cancelaciones-cfdi.dashboard') : (auth()->user()->can('cancelaciones-recibidas') ? route('cancelaciones-recibidas.index') : (auth()->user()->can('cancelaciones-solicitar') ? route('cancelaciones-cfdi.create') : route('cancelaciones-cfdi.create-massive'))) }}"
                                   class="nav-link {{ request()->routeIs('cancelaciones-cfdi.*', 'cancelaciones-recibidas.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-ban text-danger"></i>
                                    <p>Cancelaciones CFDI</p>
                                </a>
                            </li>
                        @endcanany

                        @canany(['reporte-emitidas','reporte-recibidas','determinacion-impuestos'])
                            <li class="nav-item">
                                <a href="{{ route('reportes.index') }}" class="nav-link {{ request()->routeIs('reportes.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-file-excel text-success"></i>
                                    <p>Mis Reportes</p>
                                </a>
                            </li>
                        @endcanany

                        @can('asistente-cfdi')
                            <li class="nav-item">
                                <a href="{{ route('asistente.chat') }}" class="nav-link {{ request()->routeIs('asistente.*') ? 'active' : '' }}">
                                    <i class="nav-icon fas fa-robot text-primary"></i>
                                    <p>Asistente CFDI</p>
                                </a>
                            </li>
                        @endcan

                    </ul>
                </nav>
                <!-- /.sidebar-menu -->
            </div>
            <!-- /.sidebar -->
        </aside>

        {{-- Content --}}
        @yield('content')

        {{-- Aviso de novedades. Va en el layout y no colgado del login para
             que también lo vea quien entra con la sesión ya abierta. --}}
        @auth
            @livewire('novedades-popup')
        @endauth

        <!-- Control Sidebar -->
        <aside class="control-sidebar control-sidebar-dark">
            <!-- Control sidebar content goes here -->
        </aside>
        <!-- /.control-sidebar -->

        <!-- Main Footer -->
        <footer class="main-footer">
            <strong>&copy; 2022 <a href="#">Bóveda Fiscal Digital</a>.</strong>
            <div class="float-right d-none d-sm-inline-block">
                <b>Version</b> 1.0
            </div>
        </footer>
    </div>
    <!-- ./wrapper -->
    @livewireScripts
</body>
<!-- REQUIRED SCRIPTS -->
<!-- jQuery -->
<script src="{{ asset('adminlte/plugins/jquery/jquery.min.js') }}"></script>
<!-- Bootstrap -->
<script src="{{ asset('adminlte/plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<!-- Select2 -->
<script src="{{ asset('adminlte/plugins/select2/js/select2.full.min.js') }}"></script>
<!-- overlayScrollbars -->
<script src="{{ asset('adminlte/plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js') }}"></script>

<!-- AdminLTE App -->
<script src="{{ asset('adminlte/dist/js/adminlte.js') }}"></script>
<!-- OPTIONAL SCRIPTS -->
<script src="{{ asset('adminlte/dist/js/demo.js') }}"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Toastr -->
<script src="{{ asset('adminlte/plugins/toastr/toastr.min.js') }}"></script>

<script>
    $(document).ready(function () {
        // Configuración de Toastr
        toastr.options = {
            "closeButton": true,
            "debug": false,
            "newestOnTop": false,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "preventDuplicates": false,
            "onclick": null,
            "showDuration": "300",
            "hideDuration": "1000",
            "timeOut": "5000",
            "extendedTimeOut": "1000",
            "showEasing": "swing",
            "hideEasing": "linear",
            "showMethod": "fadeIn",
            "hideMethod": "fadeOut"
        };

        // Actualizar el texto del archivo seleccionado
        $('.custom-file-input').on('change', function () {
            let fileName = $(this).val().split('\\').pop();
            $(this).next('.custom-file-label').addClass('selected').html(fileName);
        });
    });
</script>


<script src="{{ asset('adminlte/plugins/inputmask/jquery.inputmask.min.js') }}"></script>
<script>
    $(function () {
        //Initialize InputMask
        $('[data-mask]').inputmask();
    });
</script>

<script>
    $(function () {
        //Initialize Select2 Elements
        $('.select2').select2()
    })
</script>

<script>
    // Visor de XML (#modalVisorCFDI): barra con botón para descargar el XML que se está mostrando.
    // Se descarga desde el texto ya obtenido (Blob), así funciona aunque el archivo venga de un bucket en otro dominio.
    window.barraDescargaXml = function (xml, uuid) {
        window._visorXml = { contenido: xml, nombre: (uuid || 'cfdi') + '.xml' };
        return '<div class="d-flex justify-content-end align-items-center px-3 py-2 bg-light border-bottom">'
             + '<button type="button" class="btn btn-sm btn-success" onclick="descargarXmlVisor()">'
             + '<i class="fas fa-download mr-1"></i>Descargar XML</button></div>';
    };

    window.descargarXmlVisor = function () {
        const d = window._visorXml;
        if (!d) return;
        const url = URL.createObjectURL(new Blob([d.contenido], { type: 'application/xml;charset=utf-8' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = d.nombre;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    };
</script>

{{-- Features JS --}}
@yield('scripts')

</html>
