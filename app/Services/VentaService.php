<?php

namespace App\Services;

use App\Models\Arqcaja;
use App\Models\Cliente;
use App\Models\DetalleKardex;
use App\Models\DlleVenta;
use App\Models\Inventario;
use App\Models\KardexCab;
use App\Models\Mccxc;
use App\Models\RegTrans;
use App\Models\Saldocja;
use App\Models\Venta;
use Exception;
use Illuminate\Support\Facades\DB;

class VentaService
{
    /**
     * Registra una venta completa: cabecera, detalle, inventario, kardex,
     * caja/crédito y auditoría. Todo o nada dentro de una transacción.
     *
     * @param  array  $datos  Datos ya validados desde el FormRequest.
     * @return Venta
     *
     * @throws Exception  Si el stock es insuficiente o algo falla.
     */
    public function registrar(array $datos): Venta
    {
        return DB::transaction(function () use ($datos) {

            // ── 1. Validar código de venta no duplicado (dentro de la transacción) ──
            $existe = Venta::where('codigo', $datos['codigo'] ?? null)->exists();
            if (!empty($datos['codigo']) && $existe) {
                throw new Exception('Existe otra nota facturada con ese código.');
            }

            if (empty($datos['productos_detalle'])) {
                throw new Exception('La venta no se ejecuta si no hay productos.');
            }

            // ── 2. Código de venta con bloqueo (evita condición de carrera) ──
            $codigo = (int) (DB::table('ventas')->lockForUpdate()->max('codigo')) + 1;

            // ── 3. Cálculo de descuento (mismo criterio que el proceso original) ──
            $totalNeto = (float) $datos['neto'];
            $formaDesc = $datos['forma_descuento']; // 'Valor' | 'Porcentaje'
            $descValor = (float) $datos['valor_descuento'];

            if ($formaDesc === 'Valor' && $totalNeto > 0) {
                $rpd = ($descValor / $totalNeto) * 100;
                $vpd = $descValor;
            } else {
                $rpd = $descValor;
                $vpd = $totalNeto * ($rpd / 100);
            }

            // ── 4. Pago: crédito vs efectivo ──
            $totalVenta = (float) $datos['total'];
            $metodoPago = $datos['metodo_pago'];

            if ($metodoPago === 'Credito') {
                $anticipo = 0;
                $saldo = $totalVenta;
                $pagado = 0;
            } else {
                $anticipo = $totalVenta;
                $saldo = 0;
                $pagado = 1;
            }

            $fecha = now()->toDateString();
            $fechaHora = now();

            // ── 5. Cliente (con lock, porque vamos a actualizar deuda/compras) ──
            $cliente = Cliente::where('id', $datos['id_cliente'])
                ->lockForUpdate()
                ->firstOrFail();

            $glosaBase = trim(($datos['glosa'] ?? '') . " Venta Directa Nro.:{$codigo},{$cliente->nombre}");

            // ── 6. Cabecera de kardex ──
            // "numero" no es un correlativo manual: se autogenera (= id de la fila),
            // compartido entre INGRESO y EGRESO. "nro_documento" guarda el código
            // de la nota de origen (venta, compra, traspaso, etc.).
            $kardexCab = KardexCab::create([
                'id_almacen' => $datos['id_almacen'],
                'tipo_transaccion' => 'EGRESO',
                'nro_documento' => $codigo,
                'id_local' => $datos['id_local'],
                'id_vendedor' => $datos['id_vendedor'],
                'id_usuario' => $datos['id_usuario'],
                'fecha' => $fechaHora,
                'observacion' => $glosaBase,
                'activo' => 1,
            ]);

            $kardexCab->numero = $kardexCab->id;
            $kardexCab->save();

            // ── 7. Loop de productos: inventario + dlleventas + detalle_kardex ──
            $totalUnidades = 0;

            foreach ($datos['productos_detalle'] as $item) {
                $idProducto = $item['id'];
                $cantidad = (int) $item['cantidad'];
                $totalUnidades += $cantidad;

                // 7a. Bloquear la fila de inventario (producto + almacén)
                $inventario = Inventario::where('producto_id', $idProducto)
                    ->where('almacen_id', $datos['id_almacen'])
                    ->lockForUpdate()
                    ->first();

                if (!$inventario) {
                    throw new Exception("No existe registro de inventario para el producto {$idProducto} en el almacén seleccionado.");
                }

                // 7b. Snapshot ANTES del movimiento
                $cantidadAnterior = $inventario->cantidad;
                $reservadaAnterior = $inventario->cantidad_reservada;
                $disponibleAnterior = $cantidadAnterior - $reservadaAnterior;

                // 7c. Validar disponible real antes de descontar
                if ($disponibleAnterior < $cantidad) {
                    throw new Exception("Stock insuficiente para \"{$item['descripcion']}\" (disponible: {$disponibleAnterior}, solicitado: {$cantidad}).");
                }

                // 7d. Venta directa: descuenta stock físico de una vez
                $inventario->decrement('cantidad', $cantidad);
                $inventario->refresh();

                $cantidadNueva = $inventario->cantidad;
                $reservadaNueva = $inventario->cantidad_reservada; // sin cambio en venta directa
                $disponibleNuevo = $cantidadNueva - $reservadaNueva;

                // 7e. Código/descripción del producto
                $codprod = $item['codigo'] ?? optional($inventario->producto)->codigo;
                $descripcionProducto = $item['descripcion'] ?? optional($inventario->producto)->descripcion;

                // 7f. Detalle de venta
                DlleVenta::create([
                    'id_venta' => $codigo,
                    'id_dlle' => $idProducto,
                    'id_producto' => $codprod,
                    'descripcion' => $descripcionProducto,
                    'cantidad' => $cantidad,
                    'saldo_inv' => $cantidadNueva,
                    'pre_uni' => $item['precio'],
                    'descuento' => $item['descuento'],
                    'importe' => $item['importe'],
                    'total' => $item['total'],
                    'desc_total' => $item['totalDesc'],
                    'estado' => 1,
                ]);

                // 7g. Detalle de kardex, con trazabilidad completa
                DetalleKardex::create([
                    'id_kardex_cab' => $kardexCab->id,
                    'id_producto' => $idProducto,
                    'id_inventario' => $inventario->id,
                    'cantidad' => $cantidad,
                    'cantidad_anterior' => $cantidadAnterior,
                    'cantidad_nueva' => $cantidadNueva,
                    'cantidad_reservada_anterior' => $reservadaAnterior,
                    'cantidad_reservada_nueva' => $reservadaNueva,
                    'saldo_disponible_anterior' => $disponibleAnterior,
                    'saldo_disponible_nuevo' => $disponibleNuevo,
                    'precio_unitario' => $item['precio'],
                    'observacion' => "Venta Nro. {$codigo}",
                ]);
            }

            // ── 8. Cabecera de venta ──
            $venta = Venta::create([
                'codigo' => $codigo,
                'id_cliente' => $datos['id_cliente'],
                'id_vendedor' => $datos['id_vendedor'],
                'productos' => json_encode($datos['productos_detalle']),
                'impuesto' => $datos['impuesto'] ?? null,
                'neto' => $totalNeto,
                'total' => $totalVenta,
                'metodo_pago' => $metodoPago,
                'fecha' => $fecha,
                'id_local' => $datos['id_local'],
                'id_almacen' => $datos['id_almacen'],
                'anticipo' => $anticipo,
                'saldo' => $saldo,
                'pagado' => $pagado,
                'estado' => 1,
                'glosa' => $glosaBase,
                'descuento' => $vpd,
                'desc_porc' => $rpd,
                'lista' => $datos['lista'] ?? null,
                'dif' => 0,
                'entregado' => 0,
            ]);

            // ── 9. Auditoría ──
            RegTrans::create([
                'cod_trans' => $codigo,
                'movto' => 'VENTAS',
                'fecha' => $fechaHora,
                'tipo_ope' => 'registro',
                'fecha_ope' => $fechaHora,
                'hora_ope' => $fechaHora,
                'id_usuario' => $datos['id_usuario'],
                'usuario' => $datos['usuario'] ?? (string) $datos['id_usuario'],
            ]);

            // ── 10. Actualizar cliente ──
            $cliente->increment('compras', $totalUnidades);
            $cliente->ultima_compra = $fechaHora;

            // ── 11. Crédito ──
            if ($metodoPago === 'Credito') {
                $nroDias = (int) ($datos['tiempo_credito'] ?? 0);
                $fechaPago = now()->addDays($nroDias);

                Mccxc::create([
                    'mccxcid_venta' => $codigo,
                    'mccxcid_clie' => $datos['id_cliente'],
                    'mccxcid_local' => $datos['id_local'],
                    'mccxcid_cob' => $datos['id_vendedor'],
                    'mccxcfecha' => $fecha,
                    'mccxcimporte' => $totalVenta,
                    'mccxca_cuenta' => 0,
                    'mccxcsaldo' => $saldo,
                    'mccxcfepago' => $fechaPago,
                    'mccxcglosa' => $glosaBase,
                    'mccxcpagado' => 0,
                    'mccxcestado' => 1,
                ]);

                $cliente->increment('deuda', $totalVenta);
            }

            // ── 12. Efectivo ──
            if ($metodoPago === 'Efectivo') {
                $saldoCaja = Saldocja::where('id_cajero', $datos['id_vendedor'])
                    ->lockForUpdate()
                    ->first();

                if (!$saldoCaja) {
                    throw new Exception('No se encontró una caja abierta para este vendedor.');
                }

                $saldoCaja->increment('ingreso', $totalVenta);
                $saldoCaja->increment('saldo', $totalVenta);

                Arqcaja::create([
                    'id_local' => $datos['id_local'],
                    'id_cajero' => $datos['id_vendedor'],
                    'cliente' => $cliente->nombre,
                    'id_transa' => $codigo,
                    'movto' => 'VENTAS',
                    'glosa' => $glosaBase,
                    'doc_e' => 1,
                    'fecha' => $fecha,
                    'ingreso' => $totalVenta,
                    'egreso' => 0,
                    'saldo' => $saldoCaja->saldo,
                    'moneda' => 1,
                    'estado' => 1,
                ]);
            }

            $cliente->save();

            return $venta;
        });
    }
}