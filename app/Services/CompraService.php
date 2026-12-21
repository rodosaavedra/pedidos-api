<?php

namespace App\Services;

use App\Models\Arqcaja;
use App\Models\Compra;
use App\Models\DetalleKardex;
use App\Models\DlleCompra;
use App\Models\Inventario;
use App\Models\KardexCab;
use App\Models\Mccxp;
use App\Models\Proveedor;
use App\Models\RegTrans;
use App\Models\Saldocja;
use Exception;
use Illuminate\Support\Facades\DB;

class CompraService
{
    /**
     * Registra una compra completa: cabecera, detalle, inventario (ingreso),
     * kardex, caja/crédito y auditoría. Todo o nada dentro de una transacción.
     *
     * @param  array  $datos  Datos ya validados desde el FormRequest.
     * @return Compra
     *
     * @throws Exception  Si algo falla (saldo insuficiente, datos inválidos, etc.)
     */
    public function registrar(array $datos): Compra
    {
        return DB::transaction(function () use ($datos) {

            // ── 1. Validar código de compra no duplicado ──
            $existe = Compra::where('codigo', $datos['codigo'] ?? null)->exists();
            if (!empty($datos['codigo']) && $existe) {
                throw new Exception('Existe otra compra registrada con ese código.');
            }

            if (empty($datos['productos_detalle'])) {
                throw new Exception('La compra no se puede guardar sin productos.');
            }

            // ── 2. Código de compra con bloqueo (evita condición de carrera) ──
            $codigo = (int) (DB::table('compras')->lockForUpdate()->max('codigo')) + 1;

            $totalCompra = (float) $datos['total'];
            $metodoPago = $datos['metodo_pago'];

            $fecha = now()->toDateString();
            $fechaHora = now();

            // ── 3. Proveedor (con lock, por si se actualiza algo suyo más adelante) ──
            $proveedor = Proveedor::where('id', $datos['id_proveedor'])
                ->lockForUpdate()
                ->firstOrFail();

            $glosaBase = trim(($datos['glosa'] ?? '') . " Compra Directa Nro.:{$codigo}, Proveedor: {$proveedor->nombre}");

            // ── 4. Validar saldo de caja ANTES de tocar cualquier tabla (solo Efectivo) ──
            $saldoCaja = null;

            if ($metodoPago === 'Efectivo') {
                $saldoCaja = Saldocja::where('id_cajero', $datos['id_responsable'])
                    ->lockForUpdate()
                    ->first();

                if (!$saldoCaja) {
                    throw new Exception('No se encontró caja asignada al responsable. No se puede registrar la compra.');
                }

                if ((float) $saldoCaja->saldo < $totalCompra) {
                    throw new Exception(sprintf(
                        'Saldo insuficiente en caja. Disponible: %.2f | Requerido: %.2f',
                        $saldoCaja->saldo,
                        $totalCompra
                    ));
                }
            }

            // ── 5. Cabecera de kardex ──
            // "numero" se autogenera (= id de la fila), compartido entre INGRESO
            // y EGRESO. "nro_documento" guarda el código de la compra de origen.
            $kardexCab = KardexCab::create([
                'id_almacen' => $datos['id_almacen'],
                'tipo_transaccion' => 'INGRESO',
                'nro_documento' => $codigo,
                'id_local' => $datos['id_local'],
                'id_vendedor' => null,
                'id_usuario' => $datos['id_responsable'],
                'fecha' => $fechaHora,
                'observacion' => $glosaBase,
                'activo' => 1,
            ]);

            $kardexCab->numero = $kardexCab->id;
            $kardexCab->save();

            // ── 6. Loop de productos: inventario (ingreso) + dllecompras + detalle_kardex ──
            $totalUnidades = 0;

            foreach ($datos['productos_detalle'] as $item) {
                $idProducto = $item['id'];
                $cantidad = (int) $item['cantidad'];
                $totalUnidades += $cantidad;

                // 6a. Bloquear (o crear) la fila de inventario del producto/almacén
                $inventario = Inventario::where('producto_id', $idProducto)
                    ->where('almacen_id', $datos['id_almacen'])
                    ->lockForUpdate()
                    ->first();

                if (!$inventario) {
                    // Primera vez que este producto ingresa a este almacén
                    $inventario = Inventario::create([
                        'producto_id' => $idProducto,
                        'almacen_id' => $datos['id_almacen'],
                        'local_id' => $datos['id_local'],
                        'vendedor_id' => null,
                        'cantidad' => 0,
                        'cantidad_reservada' => 0,
                    ]);
                }

                // 6b. Snapshot ANTES del movimiento
                $cantidadAnterior = $inventario->cantidad;
                $reservadaAnterior = $inventario->cantidad_reservada;
                $disponibleAnterior = $cantidadAnterior - $reservadaAnterior;

                // 6c. Ingreso: suma stock físico (no toca reservas)
                $inventario->increment('cantidad', $cantidad);
                $inventario->refresh();

                $cantidadNueva = $inventario->cantidad;
                $reservadaNueva = $inventario->cantidad_reservada;
                $disponibleNuevo = $cantidadNueva - $reservadaNueva;

                // 6d. Actualizar precios del producto si vinieron en el item
                if (!empty($item['precio_compra'])) {
                    $inventario->producto()->update(['precio_compra' => (float) $item['precio_compra']]);
                }
                if (!empty($item['precio_venta'])) {
                    $inventario->producto()->update(['precio_venta' => (float) $item['precio_venta']]);
                }

                $codprod = $item['codigo'] ?? optional($inventario->producto)->codigo;
                $descripcionProducto = $item['descripcion'] ?? optional($inventario->producto)->descripcion;

                // 6e. Detalle de compra
                DlleCompra::create([
                    'id_compra' => $codigo,
                    'id_dlle' => $idProducto,
                    'id_producto' => $codprod,
                    'descripcion' => $descripcionProducto,
                    'cantidad' => $cantidad,
                    'saldo_inv' => $cantidadNueva,
                    'pre_uni' => $item['precio_compra'] ?? $item['precio'],
                    'descuento' => $item['descuento'] ?? 0,
                    'importe' => $item['importe'],
                    'total' => $item['total'],
                    'desc_total' => $item['totalDesc'] ?? 0,
                    'estado' => 1,
                ]);

                // 6f. Detalle de kardex, con trazabilidad completa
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
                    'precio_unitario' => $item['precio_compra'] ?? $item['precio'],
                    'observacion' => "Compra Nro. {$codigo}",
                ]);
            }

            // ── 7. Pago: crédito vs efectivo ──
            $anticipo = 0.0;
            $saldo = 0.0;
            $pagado = 0;

            if ($metodoPago === 'Credito') {
                $saldo = $totalCompra;
                $nroDias = (int) ($datos['tiempo_credito'] ?? 30);
                $fechaPago = now()->addDays($nroDias);

                // Nombres de columna heredados de la tabla mccxc (pensada para
                // ventas): mccxpid_venta = código de COMPRA, mccxpid_clie = id
                // de PROVEEDOR, mccxpid_cob = id del RESPONSABLE.
                Mccxp::create([
                    'mccxpid_compra' => $codigo,
                    'mccxpid_prove' => $datos['id_proveedor'],
                    'mccxpid_local' => $datos['id_local'],
                    'mccxpid_cob' => $datos['id_responsable'],
                    'mccxpfecha' => $fecha,
                    'mccxpimporte' => $totalCompra,
                    'mccxpa_cuenta' => 0,
                    'mccxpsaldo' => $saldo,
                    'mccxpfepago' => $fechaPago,
                    'mccxpglosa' => $glosaBase,
                    'mccxppagado' => 0,
                    'mccxpestado' => 1,
                    'mccxpcontacto' => $datos['id_proveedor'],
                ]);
            } else {
                $pagado = 1;
                $anticipo = $totalCompra;
            }

            // ── 8. Efectivo: caja (egreso, porque sale dinero) ──
            if ($metodoPago === 'Efectivo') {
                $saldoCaja->decrement('egreso', -$totalCompra === 0 ? 0 : 0); // no-op de seguridad, ver nota abajo
                $saldoCaja->increment('egreso', $totalCompra);
                $saldoCaja->decrement('saldo', $totalCompra);

                Arqcaja::create([
                    'id_local' => $datos['id_local'],
                    'id_cajero' => $datos['id_responsable'],
                    'cliente' => $proveedor->nombre,
                    'id_transa' => $codigo,
                    'movto' => 'COMPRAS',
                    'glosa' => $glosaBase,
                    'doc_e' => 1,
                    'fecha' => $fecha,
                    'ingreso' => 0,
                    'egreso' => $totalCompra,
                    'saldo' => $saldoCaja->saldo,
                    'moneda' => 1,
                    'estado' => 1,
                ]);
            }

            // ── 9. Cabecera de compra ──
            $compra = Compra::create([
                'codigo' => $codigo,
                'id_proveedor' => $datos['id_proveedor'],
                'id_usuario' => $datos['id_responsable'],
                'productos' => json_encode($datos['productos_detalle']),
                'impuesto' => $datos['impuesto'] ?? null,
                'neto' => $datos['neto'] ?? null,
                'total' => $totalCompra,
                'metodo_pago' => $metodoPago,
                'fecha' => $fecha,
                'id_local' => $datos['id_local'],
                'id_almacen' => $datos['id_almacen'],
                'pagado' => $pagado,
                'estado' => 1,
                'glosa' => $glosaBase,
                'descuento' => $datos['descuento'] ?? 0,
                'desc_porc' => $datos['desc_porc'] ?? 0,
                'anticipo' => $anticipo,
                'saldo' => $saldo,
                'fecharemi' => $datos['fecharemi'] ?? null,
                'notaremi' => $datos['notaremi'] ?? null,
                'contacto' => $datos['id_proveedor'],
            ]);

            // ── 10. Auditoría ──
            RegTrans::create([
                'cod_trans' => $codigo,
                'movto' => 'COMPRAS',
                'fecha' => $fechaHora,
                'tipo_ope' => 'registro',
                'fecha_ope' => $fechaHora,
                'hora_ope' => $fechaHora,
                'id_usuario' => $datos['id_responsable'],
                'usuario' => $datos['usuario'] ?? (string) $datos['id_responsable'],
            ]);

            return $compra;
        });
    }
}