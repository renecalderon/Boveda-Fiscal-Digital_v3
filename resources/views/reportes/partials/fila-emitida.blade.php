@php
    $view = $emitida['@view'] ?? [];
@endphp
<tr>
    <td>{{ $key + 1 }}</td>
    <td></td>
    <td></td>
    <td>{{ $view['tipo_comprobante'] ?? '' }}</td>
    <td>{{ $view['metodo_pago'] ?? '' }}</td>
    <td>{{ $view['forma_pago'] ?? '' }}</td>
    <td>{{ $view['fecha_factura'] ?? '' }}</td>
    <td>{{ $view['fecha_timbrado'] ?? '' }}</td>
    <td><code>{{ ($view['serie'] ?? '') }}-{{ ($view['folio'] ?? '') }}</code></td>
    <td><code>{{ $view['vin_principal'] ?? '' }}</code></td>
    <td><code>{{ $view['clave_vehicular'] ?? '' }}</code></td>
    <td><code>{{ $view['niv'] ?? '' }}</code></td>
    <td>{{ $view['modelo'] ?? '' }}</td>
    <td class="text-right">{{ !empty($view['monto_adquisicion']) ? number_format($view['monto_adquisicion'], 2) : 0 }}</td>
    <td class="text-right">{{ !empty($view['monto_enajenacion']) ? number_format($view['monto_enajenacion'], 2) : 0 }}</td>
    <td class="text-right">{{ !empty($view['valor']) ? number_format($view['valor'], 2) : 0 }}</td>
    <td>{{ $view['amda'] ?? '' }}</td>
    <td><code>{{ strtoupper($view['uuid'] ?? '') }}</code></td>
    <td>{{ $view['tipo_relacion'] ?? '' }}</td>
    <td><code>{{ $view['cfdi_relacionado'] ?? '' }}</code></td>
    <td>{{ $view['fecha_cfdi_relacionado'] ?? '' }}</td>
    <td class="text-right">{{ is_numeric($view['total_cfdi_relacionado'] ?? null) ? number_format($view['total_cfdi_relacionado'], 2) : 0 }}</td>
    <td class="text-right">{{ number_format($view['iva_cfdi_relacionado'] ?? 0, 2) }}</td>
    <td>{{ $view['metodo_cfdi_relacionado'] ?? '' }}</td>
    <td>{{ $view['estado_cfdi_relacionado'] ?? '' }}</td>
    <td>{{ $view['categoria_cfdi_relacionado'] ?? '' }}</td>
    <td>{{ $view['regimen_fiscal_emisor'] ?? '' }}</td>
    <td>{{ substr($view['nombre_emisor'] ?? '', 0, 40) }}</td>
    <td>{{ $view['rfc_emisor'] ?? '' }}</td>
    <td>{{ substr($view['nombre_receptor'] ?? '', 0, 40) }}</td>
    <td>{{ $view['rfc_receptor'] ?? '' }}</td>
    <td>{{ $view['regimen_fiscal_receptor'] ?? '' }}</td>
    <td>{{ substr($view['concepto'] ?? '', 0, 40) }}</td>
    <td>{{ $view['moneda'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['tipo_cambio'] ?? 0, 6) }}</td>
    <td class="text-right">${{ number_format($view['total_original'] ?? 0, 2) }}</td>
    <td class="text-right">${{ number_format($view['subtotal'] ?? 0, 2) }}</td>
    <td class="text-right">{{ number_format($view['porcentaje_iva'] ?? 0, 2) }}</td>
    <td class="text-right">${{ number_format($view['total_impuestos_trasladados'] ?? 0, 2) }}</td>
    <td class="text-right">${{ number_format($view['descuento'] ?? 0, 2) }}</td>
    <td class="text-right"><strong>${{ number_format($view['total'] ?? 0, 2) }}</strong></td>
    <td class="text-right">${{ number_format($view['total_impuestos_retenidos'] ?? 0, 2) }}</td>
    <td class="text-right">0</td>
    <td class="text-right">0</td>
    <td class="text-right">0</td>
    <td class="text-right">${{ number_format($view['total_impuestos_trasladados'] ?? 0, 2) }}</td>
    <td class="text-right">${{ number_format($view['total_impuestos_trasladados'] ?? 0, 2) }}</td>
    <td class="text-right">{{ number_format($view['porcentaje_iva'] ?? 0, 2) }}</td>
    <td>{{ $view['uso_cfdi'] ?? '' }}</td>
    <td><span class="badge badge-secondary">{{ $view['estado_sat'] ?? '' }}</span></td>
    <td>{{ $view['fecha_cancelacion'] ?? '' }}</td>
    <td>{{ $view['mes_cancelacion'] ?? '' }}</td>
    <td>{{ $view['ano_cancelacion'] ?? '' }}</td>
    <td>{{ $view['categoria'] ?? '' }}</td>
    <td><code>{{ $view['uuid_anticipo'] ?? '' }}</code></td>
    <td>{{ $view['fecha_anticipo'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['total_anticipo'] ?? 0, 2) }}</td>
    <td>{{ $view['metodo_anticipo'] ?? '' }}</td>
    <td>{{ $view['estado_anticipo'] ?? '' }}</td>
    <td>{{ $view['categoria_anticipo'] ?? '' }}</td>
    <td><code>{{ $view['uuid_origen'] ?? '' }}</code></td>
    <td>{{ $view['fecha_origen'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['total_origen'] ?? 0, 2) }}</td>
    <td>{{ $view['metodo_origen'] ?? '' }}</td>
    <td>{{ $view['estado_origen'] ?? '' }}</td>
    <td>{{ $view['categoria_origen'] ?? '' }}</td>
    <td><code>{{ $view['uuid_pago'] ?? '' }}</code></td>
    <td>{{ $view['fecha_pago'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['total_pago'] ?? 0, 2) }}</td>
    <td>{{ $view['metodo_pago_comp'] ?? '' }}</td>
    <td>{{ $view['estado_pago'] ?? '' }}</td>
    <td>{{ $view['categoria_pago'] ?? '' }}</td>
    <td><code>{{ $view['uuid_nc'] ?? '' }}</code></td>
    <td>{{ $view['fecha_nc'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['total_nc'] ?? 0, 2) }}</td>
    <td>{{ $view['metodo_nc'] ?? '' }}</td>
    <td>{{ $view['estado_nc'] ?? '' }}</td>
    <td>{{ $view['categoria_nc'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['saldo'] ?? 0, 2) }}</td>
    <td class="text-right">{{ number_format($view['diferencia_anticipo'] ?? 0, 2) }}</td>
    <td>{{ $view['erp_modulo'] ?? '' }}</td>
    <td>{{ $view['erp_serie_folio'] ?? '' }}</td>
    <td>{{ $view['erp_mov'] ?? '' }}</td>
    <td class="text-right">{{ number_format($view['erp_importe'] ?? 0, 2) }}</td>
    <td class="text-right">{{ number_format($view['erp_impuesto1'] ?? 0, 2) }}</td>
    <td>{{ $view['erp_estatus'] ?? '' }}</td>
    <td><code>{{ $view['erp_uuid'] ?? '' }}</code></td>
    <td>{{ $view['erp_fecha_emision'] ?? '' }}</td>
    <td>{{ $view['erp_fecha_timbrado'] ?? '' }}</td>
    <td>{{ $view['erp_cancelado'] ?? '' }}</td>
    <td>{{ $view['erp_rfc'] ?? '' }}</td>
    <td>{{ $view['erp_nombre'] ?? '' }}</td>
    <td>{{ $view['erp_fecha'] ?? '' }}</td>
    <td>{{ $view['erp_aplica_cancela'] ?? '' }}</td>
    <td>{{ $view['erp_aplica_cancela_folio'] ?? '' }}</td>
    <td>{{ $view['erp_aplica_cancela_uuid'] ?? '' }}</td>
</tr>
