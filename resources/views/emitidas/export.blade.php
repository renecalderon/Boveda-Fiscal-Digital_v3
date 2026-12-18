<!DOCTYPE html>
<html>
<head>
    <title>Reporte de Facturas Emitidas</title>
</head>
<body>
    <table border="1">
        <thead>
            <tr>
                @include('emitidas._columnas_header')
            </tr>
        </thead>
        <tbody>
            @foreach ($facturas as $factura)
                <tr>
                    @include('emitidas._columnas_row')
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
</body>
</html>