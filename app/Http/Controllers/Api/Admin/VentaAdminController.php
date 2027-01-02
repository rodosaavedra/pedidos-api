<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarVentaRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class VentaAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('ventas as v')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.id_cliente')
            ->leftJoin('vendedores as ven', 'ven.id', '=', 'v.id_vendedor')
            ->select('v.*', 'c.nombre as cliente', 'ven.nombre as vendedor');

        foreach (['id_cliente', 'id_vendedor', 'estado'] as $field) {
            if ($request->filled($field)) {
                $query->where("v.$field", $request->input($field));
            }
        }

        if ($request->filled('desde')) {
            $query->whereDate('v.fecha', '>=', $request->input('desde'));
        }

        if ($request->filled('hasta')) {
            $query->whereDate('v.fecha', '<=', $request->input('hasta'));
        }

        return response()->json([
            'success' => true,
            'data' => $query
                ->orderByDesc('v.fecha')
                ->orderByDesc('v.codigo')
                ->paginate(min(max($request->integer('per_page', 50), 1), 100)),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $venta = DB::table('ventas as v')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.id_cliente')
            ->leftJoin('vendedores as ven', 'ven.id', '=', 'v.id_vendedor')
            ->where('v.id', $id)
            ->select('v.*', 'c.nombre as cliente', 'ven.nombre as vendedor')
            ->first();

        if (!$venta) {
            return response()->json([
                'success' => false,
                'message' => 'Venta no encontrada.',
            ], 404);
        }

        $venta->detalles = DB::table('dlleventas')
            ->where('id_venta', $id)
            ->where('estado', 1)
            ->get();

        $venta->cuentas_por_cobrar = DB::table('mccxc')
            ->where('mccxcid_venta', $venta->codigo)
            ->where('mccxcestado', 1)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $venta,
        ]);
    }

    public function store(RegistrarVentaRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $venta = DB::transaction(function () use ($data) {

                /*
                 * Validar almacén y local.
                 */
                $almacen = DB::table('almacenes')
                    ->where('id', $data['id_almacen'])
                    ->where('id_local', $data['id_local'])
                    ->where('estado', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$almacen) {
                    throw new \RuntimeException(
                        'El almacén no existe, está inactivo o no pertenece al local seleccionado.'
                    );
                }

                /*
                 * Bloquear y comprobar cliente.
                 */
                $cliente = DB::table('clientes')
                    ->where('id', $data['id_cliente'])
                    ->lockForUpdate()
                    ->first();

                if (!$cliente) {
                    throw new \RuntimeException('El cliente no existe.');
                }

                /*
                 * Validar vendedor.
                 */
                /*
                 * El vendedor es el mismo usuario autenticado.
                 */
                $idVendedor = (int) $data['id_usuario'];

                if ((int) $data['id_vendedor'] !== $idVendedor) {
                    throw new \RuntimeException(
                        'El vendedor debe corresponder al usuario que registra la venta.'
                    );
                }

                /*
                 * Generar código de venta.
                 */
                $codigo = $data['codigo']
                    ?? ((int) DB::table('ventas')
                        ->lockForUpdate()
                        ->max('codigo') + 1);

                if (DB::table('ventas')->where('codigo', $codigo)->exists()) {
                    throw new \RuntimeException('El código de venta ya existe.');
                }

                $total = round((float) $data['total'], 2);
                $metodoPago = $data['metodo_pago'];

                /*
                 * Determinar anticipo y saldo según forma de pago.
                 */
                $anticipo = match ($metodoPago) {
                    'Efectivo' => $total,
                    'Mixto' => round((float) $data['anticipo'], 2),
                    default => 0,
                };

                $saldo = round(max(0, $total - $anticipo), 2);
                $fecha = now()->toDateString();

                /*
                 * Registrar cabecera de venta.
                 */
                $ventaId = DB::table('ventas')->insertGetId([
                    'codigo' => $codigo,
                    'id_cliente' => $data['id_cliente'],
                    'id_vendedor' => $idVendedor,
                    'productos' => json_encode(
                        $data['productos_detalle'],
                        JSON_UNESCAPED_UNICODE
                    ),
                    'impuesto' => $data['impuesto'] ?? 0,
                    'neto' => $data['neto'],
                    'total' => $total,
                    'metodo_pago' => $metodoPago,
                    'fecha' => $fecha,
                    'id_local' => $data['id_local'],
                    'id_almacen' => $data['id_almacen'],
                    'anticipo' => $anticipo,
                    'saldo' => $saldo,
                    'pagado' => $saldo <= 0 ? 1 : 0,
                    'estado' => 1,
                    'glosa' => $data['glosa'] ?? null,
                    'descuento' => $data['valor_descuento'] ?? 0,
                    'desc_porc' => ($data['forma_descuento'] ?? '') === 'Porcentaje'
                        ? ($data['valor_descuento'] ?? 0)
                        : 0,
                    'lista' => $data['lista'] ?? null,
                    'dif' => 0,
                    'entregado' => 1,
                    'estado_pago' => $saldo <= 0 ? 'Pagado' : 'Pendiente',
                ]);

                /*
                 * Procesar detalles, inventario y kardex.
                 */
                $movimientosKardex = [];

                foreach ($data['productos_detalle'] as $line) {
                    $productId = (int) $line['id'];

                    $product = DB::table('productos')
                        ->where('id', $productId)
                        ->lockForUpdate()
                        ->first();

                    if (!$product) {
                        throw new \RuntimeException(
                            "El producto $productId no existe."
                        );
                    }

                    $qty = (int) $line['cantidad'];
                    $sinInventario = (int) ($product->sin_inv ?? 0) === 1;

                    $newStock = 0;

                    /*
                     * Los productos sin_inv = 1 no modifican inventario.
                     */
                    if (!$sinInventario) {
                        $inventarios = DB::table('inventario')
                            ->where('id_local', $data['id_local'])
                            ->where('id_almacen', $data['id_almacen'])
                            ->where('id_producto', $productId)
                            ->where('estado', 1)
                            ->lockForUpdate()
                            ->get();

                        if ($inventarios->count() > 1) {
                            throw new \RuntimeException(
                                "El producto {$line['descripcion']} tiene registros duplicados de inventario en este almacén."
                            );
                        }

                        $inventory = $inventarios->first();

                        if (!$inventory || (int) $inventory->stock < $qty) {
                            throw new \RuntimeException(
                                "Stock insuficiente para el producto {$line['descripcion']}."
                            );
                        }

                        $newStock = (int) $inventory->stock - $qty;

                        DB::table('inventario')
                            ->where('id', $inventory->id)
                            ->update([
                                'stock' => $newStock,
                                'ventas' => (int) ($inventory->ventas ?? 0) + $qty,
                                'fecha' => now(),
                            ]);

                        $movimientosKardex[] = [
                            'id_almacen' => $data['id_almacen'],
                            'id_producto' => $productId,
                            'cod_producto' => mb_substr(
                                (string) ($line['codigo'] ?? $product->codigo ?? ''),
                                0,
                                50
                            ),
                            'descripcion' => mb_substr(
                                (string) ($line['descripcion'] ?? $product->descripcion ?? ''),
                                0,
                                255
                            ),
                            'codigo' => $codigo,
                            'fecha' => $fecha,
                            'movto' => 'Venta',
                            'ingreso' => 0,
                            'egreso' => $qty,
                            'saldo' => $newStock,
                            'estado' => 1,
                        ];
                    }

                    $price = (float) $line['precio'];
                    $discount = (float) ($line['descuento'] ?? 0);

                    $importe = (float) (
                        $line['importe'] ?? ($qty * $price)
                    );

                    $lineTotal = (float) (
                        $line['totalDesc']
                        ?? $line['total']
                        ?? max(0, $importe - $discount)
                    );

                    /*
                     * Registrar detalle de venta.
                     */
                    DB::table('dlleventas')->insert([
                        'id_venta' => $ventaId,
                        'id_dlle' => $productId,
                        'id_producto' => (string) $productId,
                        'descripcion' => $line['descripcion'],
                        'cantidad' => $qty,
                        'saldo_inv' => $newStock,
                        'pre_uni' => $price,
                        'descuento' => $discount,
                        'importe' => $importe,
                        'total' => $lineTotal,
                        'desc_total' => $discount,
                        'estado' => 1,
                        'sin_inv' => $product->sin_inv,
                    ]);
                }

                /*
                 * Crear cabecera y movimientos de kardex solamente
                 * cuando existen productos inventariables.
                 */
                if (count($movimientosKardex) > 0) {
                    $kardexCode = (int) DB::table('cab_kardex')
                        ->lockForUpdate()
                        ->max('codigo') + 1;

                    DB::table('cab_kardex')->insert([
                        'codigo' => $kardexCode,
                        'id_respon' => $data['id_usuario'],
                        'id_almacen' => $data['id_almacen'],
                        'nrotrans_ini' => $codigo,
                        'productos' => json_encode(
                            $movimientosKardex,
                            JSON_UNESCAPED_UNICODE
                        ),
                        'fecha' => $fecha,
                        'tipo_trans' => 'Venta',
                        'motivo' => 'Venta',
                        'glosa' => $data['glosa'] ?? null,
                        'estado' => 1,
                    ]);

                    foreach ($movimientosKardex as $movimiento) {
                        $movimiento['id_kardex'] = $kardexCode;

                        DB::table('kardex')->insert($movimiento);
                    }
                }

                /*
                 * Registrar cuenta por cobrar únicamente si queda saldo.
                 */
                if ($saldo > 0) {
                    DB::table('mccxc')->insert([
                        'mccxcid_venta' => $codigo,
                        'mccxcid_clie' => $data['id_cliente'],
                        'mccxcid_local' => $data['id_local'],
                        'mccxcid_cob' => $data['id_usuario'],
                        'mccxcfecha' => $fecha,
                        'mccxcimporte' => $total,
                        'mccxca_cuenta' => $anticipo,
                        'mccxcsaldo' => $saldo,
                        'mccxcfepago' => null,
                        'mccxcglosa' => $data['glosa'] ?? null,
                        'mccxcpagado' => 0,
                        'mccxcestado' => 1,
                    ]);

                    DB::table('clientes')
                        ->where('id', $data['id_cliente'])
                        ->increment('deuda', $saldo);
                }

                /*
                 * Registrar ingreso de caja únicamente por el efectivo
                 * realmente recibido: total en efectivo o anticipo en mixto.
                 *
                 * doc_e = 1: ingreso.
                 * doc_e = 2: egreso.
                 */
                if ($anticipo > 0) {
                    $caja = DB::table('_saldocja')
                        ->where('id_local', $data['id_local'])
                        ->where('id_cajero', $data['id_usuario'])
                        ->lockForUpdate()
                        ->first();

                    if (!$caja) {
                        throw new \RuntimeException(
                            'No existe un registro de caja en _saldocja para este usuario y local. Configure la caja antes de registrar ventas en efectivo.'
                        );
                    }

                    $saldoAnteriorCaja = (float) ($caja->saldo ?? 0);

                    $nuevoSaldoCaja = round(
                        $saldoAnteriorCaja + $anticipo,
                        2
                    );

                    /*
                     * Obtener el saldo anterior del libro de caja.
                     */
                    $ultimoMovimiento = DB::table('_arqcaja')
                        ->where('id_local', $data['id_local'])
                        ->where('id_cajero', $data['id_usuario'])
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();

                    $saldoAnteriorArqueo = $ultimoMovimiento
                        ? (float) ($ultimoMovimiento->saldo ?? 0)
                        : $saldoAnteriorCaja;

                    $nuevoSaldoArqueo = round(
                        $saldoAnteriorArqueo + $anticipo,
                        2
                    );

                    /*
                     * Registrar el ingreso en el libro de caja.
                     */
                    DB::table('_arqcaja')->insert([
                        'id_local' => $data['id_local'],
                        'id_cajero' => $data['id_usuario'],
                        'cliente' => mb_substr(
                            (string) $cliente->nombre,
                            0,
                            150
                        ),
                        'id_transa' => $codigo,
                        'movto' => 'VENTAS',
                        'glosa' => 'Venta Directa Nro.:' . $codigo . ',' . $cliente->nombre,
                        'doc_e' => 1,
                        'fecha' => $fecha,
                        'ingreso' => $anticipo,
                        'egreso' => 0,
                        'saldo' => $nuevoSaldoArqueo,
                        'moneda' => 1,
                        'estado' => 1,
                    ]);

                    /*
                     * Actualizar el acumulado y saldo de caja.
                     */
                    DB::table('_saldocja')
                        ->where('id', $caja->id)
                        ->update([
                            'ingreso' => round(
                                (float) ($caja->ingreso ?? 0) + $anticipo,
                                2
                            ),
                            'saldo' => $nuevoSaldoCaja,
                        ]);
                }

                return DB::table('ventas')
                    ->where('id', $ventaId)
                    ->first();
            }, 3);

            return response()->json([
                'success' => true,
                'message' => 'Venta registrada correctamente.',
                'data' => $venta,
            ], 201);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error_type' => get_class($e),
            ], 422);
        }
    }
}
