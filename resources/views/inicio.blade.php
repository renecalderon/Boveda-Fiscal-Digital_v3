<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ env('APP_NAME') }}</title>
    <link rel="icon" href="{{ asset('adminlte/dist/img/logo.png') }}" type="image/x-icon">

    <!-- Google Font: Source Sans Pro -->
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/fontawesome-free/css/all.min.css') }}">

    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/overlayScrollbars/css/OverlayScrollbars.min.cs') }}s">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{ asset('adminlte/dist/css/adminlte.min.css') }}">
    {{-- Feature CSS --}}
    @yield('features')
    @livewireStyles
</head>

<body class="hold-transition layout-top-nav">
    <div class="wrapper">

        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand-md navbar-dark fixed-top" style="background-color: #1a2b3c;">
            <div class="container">
                <!-- Logo -->
                <a href="{{ url('/') }}" class="navbar-brand">
                    <img src="{{ asset('adminlte/dist/img/logotipo.png') }}" alt="Logotipo"
                        class="brand-image" style="opacity: .9; height: 40px;">
                    <span class="brand-text font-weight-bold text-white"></span>
                </a>
        
                <!-- Botón de colapso para dispositivos móviles -->
                <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarCollapse"
                    aria-controls="navbarCollapse" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
        
                <!-- Menú -->
                <div class="collapse navbar-collapse" id="navbarCollapse">
                    <ul class="navbar-nav ml-auto">
                        <li class="nav-item">
                            <a href="{{ url('/') }}" class="nav-link text-white font-weight-bold">Inicio</a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link text-white font-weight-bold">Contacto</a>
                        </li>
                        <li class="nav-item">
                            <a href="login/" class="nav-link text-white font-weight-bold">Login</a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
        <!-- /.navbar -->

        <div class="content-wrapper" style="margin-top: 70px;">
            <div class="content-header">
                <div class="container">
                    <div class="row mb-2">
                        <div class="col-sm-6">

                        </div>
                    </div>
                </div>
            </div>

            <div class="content">
                <div class="container">

                    <div class="card card-solid">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-12 col-sm-6">
                                    <div class="col-12">
                                        <img src="{{ asset('adminlte/dist/img/home.jpg') }}" class="product-image" alt="Product Image">
                                    </div>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <h2 class="my-3">Gestión de Facturas Electrónicas</h2>
                                    <p class="text-lg">
                                        Bienvenidos a <b>Boveda Fiscal Digital</b> al portal de gestión de Facturas Electrónicas.
                                    </p>
                                    <hr>
                                </div>
                            </div>
                        </div>
                    </div>

                    
                    
            <!-- Sección de contacto -->
            <div class="row mt-5">
                <div class="col-12 mt-3 text-center">
                    <h2>¿Necesita ayuda?</h2>
                    <p class="text-muted">Contáctenos para resolver cualquier duda o inconveniente.</p>
                    <a href="#" class="btn btn-info btn-lg"><i class="fas fa-envelope"></i> Contáctenos</a>
                </div>
            </div>

                </div>
            </div>
        </div>


        <!-- Control Sidebar -->
        <aside class="control-sidebar control-sidebar-dark">
            <!-- Control sidebar content goes here -->
        </aside>
        <!-- /.control-sidebar -->

        <!-- Main Footer -->
        <footer class="main-footer">
            <strong>Copyright &copy; 2022 <a href="#">Bóveda Fiscal Digital</a>.</strong>
            <div class="float-right d-none d-sm-inline">
                <b>Version</b> 4.0
            </div>
        </footer>
    </div>


    <!-- REQUIRED SCRIPTS -->
    <!-- jQuery -->
    <script src="{{ asset('adminlte/plugins/jquery/jquery.min.js') }}"></script>
    <!-- Bootstrap -->
    <script src="{{ asset('adminlte/plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <!-- overlayScrollbars -->
    <script src="{{ asset('adminlte/plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js') }}"></script>

    <!-- AdminLTE App -->
    <script src="{{ asset('adminlte/dist/js/adminlte.js') }}"></script>
    <!-- OPTIONAL SCRIPTS -->
    <script src="{{ asset('adminlte/dist/js/demo.js') }}"></script>

    {{-- Features JS --}}
    @yield('scripts')
</body>

</html>
