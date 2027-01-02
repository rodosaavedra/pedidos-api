<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarCompraRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class CompraAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'p.id', '=', 'c.id_proveedor')
            ->select('c.*', 'p.nombre as proveedor');

        foreach (['id_proveedor', 'estado'] as $field) {
            if ($request->filled($field)) {
                $query->where("c.$field", $request->input($field));
            }
        }

        if ($request->filled('desde')) {
            $query->whereDate('c.fecha', '>=', $request->input('desde'));
        }

        if ($request->filled('hasta')) {
            $query->whereDate('c.fecha', '<=', $request->input('hasta'));
        }

        return response()->json([
            'success' => true,
            'data' => $query
                ->orderByDesc('c.fecha')
                ->orderByDesc('c.codigo')
                ->paginate(min(max($request->integer('per_page', 50), 1), 100)),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $compra = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'p.id', '=', 'c.id_proveedor')
            ->where('c.id', $id)
            ->select('c.*', 'p.nombre as proveedor')
            ->first();

        if (!$compra) {
            return response()->json([
                'success' => false,
                'message' => 'Compra no encontrada.',
            ], 404);
        }

        $compra->detalles = DB::table('dllecompras')
            ->where('id_compra', $id)
            ->where('estado', 1)
            ->get();

        $compra->cuentas_por_pagar = DB::table('mccxp')
            ->where('mccxpid_venta', $compra->codigo)
            ->where('mccxpid_clie', $compra->id_proveedor)
            ->where('mccxpestado', 1)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $compra,
        ]);
    }

    public function store(RegistrarCompraRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $compra = DB::transaction(function () use ($data) {

                $almacen = DB::table('almacenes')
                    ->where('id', $data['id_almacen'])
                    ->where('id_local', $data['id_local'])
                    ->where('estado', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$almacen) {
                    throw new \RuntimeException(
                        'El almacén no pertenece al local seleccionado o está inactivo.'
                    );
                }

                $proveedor = DB::table('proveedores')
                    ->where('id', $data['id_proveedor'])
                    ->lockForUpdate()
                    ->first();

                if (!$proveedor) {
                    throw new \RuntimeException('El proveedor no existe.');
                }

                $codigo = $data['codigo']
                    ?? ((int) DB::table('compras')->lockForUpdate()->max('codigo') + 1);

                if (DB::table('compras')->where('codigo', $codigo)->exists()) {
                    throw new \RuntimeException('El código de compra ya existe.');
                }

                $total = round((float) $data['total'], 2);
                $efectivo = round((float) $data['monto_efectivo'], 2);
                $saldo = round((float) $data['monto_credito'], 2);

                $fecha = $data['fecha'];

                $compraId = DB::table('compras')->insertGetId([
                    'codigo' => $codigo,
                    'id_proveedor' => $data['id_proveedor'],
                    'id_usuario' => $data['id_responsable'],
                    'productos' => json_encode(
                        $data['productos_detalle'],
                        JSON_UNESCAPED_UNICODE
                    ),
                    'impuesto' => $data['impuesto'] ?? 0,
                    'neto' => $data['neto'],
                    'total' => $total,
                    'metodo_pago' => $data['metodo_pago'],
                    'fecha' => $fecha,
                    'id_local' => $data['id_local'],
                    'id_almacen' => $data['id_almacen'],
                    'pagado' => $saldo <= 0 ? 1 : 0,
                    'estado' => 1,
                    'glosa' => $data['glosa'] ?? null,
                    'descuento' => $data['descuento'] ?? 0,
                    'desc_porc' => $data['desc_porc'] ?? 0,
                    'anticipo' => $efectivo,
                    'saldo' => $saldo,
                    'fecharemi' => $data['fecharemi'] ?? null,
                    'notaremi' => $data['notaremi'] ?? 0,
                    // contacto se omite: la columna debe permitir NULL.
                ]);

                $movimientos = [];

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

                    if ((int) ($product->sin_inv ?? 0) === 1) {
                        throw new \RuntimeException(
                            "El producto {$product->codigo} no controla inventario y no puede comprarse desde este módulo."
                        );
                    }

                    $qty = (int) $line['cantidad'];
                    $price = (float) $line['precio_compra'];
                    $discount = (float) ($line['descuento'] ?? 0);
                    $importe = (float) $line['importe'];
                    $lineTotal = (float) $line['total'];

                    $codigoProducto = mb_substr(
                        (string) ($line['codigo'] ?? $product->codigo ?? ''),
                        0,
                        50
                    );

                    $descripcion = (string) (
                        $line['descripcion'] ?? $product->descripcion ?? ''
                    );

                    $detalleId = DB::table('dllecompras')->insertGetId([
                        'id_compra' => $compraId,
                        'id_dlle' => $productId,
                        'id_producto' => (string) $productId,
                        'descripcion' => $descripcion,
                        'cantidad' => $qty,
                        'saldo_inv' => 0,
                        'pre_uni' => $price,
                        'descuento' => $discount,
                        'importe' => $importe,
                        'total' => $lineTotal,
                        'desc_total' => $discount,
                        'estado' => 1,
                    ]);

                    $inventarios = DB::table('inventario')
                        ->where('id_local', $data['id_local'])
                        ->where('id_almacen', $data['id_almacen'])
                        ->where('id_producto', $productId)
                        ->lockForUpdate()
                        ->get();

                    if ($inventarios->count() > 1) {
                        throw new \RuntimeException(
                            "El producto $productId tiene registros duplicados de inventario en el almacén."
                        );
                    }

                    $inventory = $inventarios->first();

                    if ($inventory) {
                        $newStock = (int) $inventory->stock + $qty;

                        DB::table('inventario')
                            ->where('id', $inventory->id)
                            ->update([
                                'stock' => $newStock,
                                'compras' => (int) ($inventory->compras ?? 0) + $qty,
                                'cod_producto' => $codigoProducto,
                                'descripcion' => $descripcion,
                                'estado' => 1,
                                'fecha' => now(),
                            ]);
                    } else {
                        $newStock = $qty;

                        DB::table('inventario')->insert([
                            'id_local' => $data['id_local'],
                            'id_almacen' => $data['id_almacen'],
                            'id_producto' => $productId,
                            'cod_producto' => $codigoProducto,
                            'descripcion' => $descripcion,
                            'stock' => $qty,
                            'estado' => 1,
                            'ventas' => 0,
                            'compras' => $qty,
                            'fecha' => now(),
                            'sin_inv' => $product->sin_inv,
                        ]);
                    }

                    DB::table('dllecompras')
                        ->where('id', $detalleId)
                        ->update(['saldo_inv' => $newStock]);

                    $movimientos[] = [
                        'id_almacen' => $data['id_almacen'],
                        'id_producto' => $productId,
                        'cod_producto' => $codigoProducto,
                        'descripcion' => mb_substr($descripcion, 0, 255),
                        'codigo' => $codigo,
                        'fecha' => $fecha,
                        'movto' => 'Compra',
                        'ingreso' => $qty,
                        'egreso' => 0,
                        'saldo' => $newStock,
                        'estado' => 1,
                    ];

                    DB::table('productos')
                        ->where('id', $productId)
                        ->update([
                            'precio_compra' => $price,
                        ]);
                }

                if (count($movimientos) > 0) {

                    $kardexCode = (int) DB::table('cab_kardex')
                        ->lockForUpdate()
                        ->max('codigo') + 1;

                    DB::table('cab_kardex')->insert([
                        'codigo' => $kardexCode,
                        'id_respon' => $data['id_responsable'],
                        'id_almacen' => $data['id_almacen'],
                        'nrotrans_ini' => $codigo,
                        'productos' => json_encode(
                            $movimientos,
                            JSON_UNESCAPED_UNICODE
                        ),
                        'fecha' => $fecha,
                        'tipo_trans' => 'Compra',
                        'motivo' => 'Compra',
                        'glosa' => $data['glosa'] ?? null,
                        'estado' => 1,
                    ]);

                    foreach ($movimientos as $movimiento) {
                        $movimiento['id_kardex'] = $kardexCode;
                        DB::table('kardex')->insert($movimiento);
                    }
                }

                /*
                 * Crear CxP solamente por el saldo pendiente.
                 * mccxpcontacto se omite y queda NULL.
                 */
                if ($saldo > 0) {

                    DB::table('mccxp')->insert([
                        'mccxpid_venta' => $codigo,
                        'mccxpid_clie' => $data['id_proveedor'],
                        'mccxpid_local' => $data['id_local'],
                        'mccxpid_cob' => $data['id_responsable'],
                        'mccxpfecha' => $fecha,
                        'mccxpimporte' => $total,
                        'mccxpa_cuenta' => $efectivo,
                        'mccxpsaldo' => $saldo,
                        'mccxpfepago' => null,
                        'mccxpglosa' => $data['glosa'] ?? null,
                        'mccxppagado' => 0,
                        'mccxpestado' => 1,
                        // mccxpcontacto se omite y queda NULL.
                    ]);

                    DB::table('proveedores')
                        ->where('id', $data['id_proveedor'])
                        ->update([
                            'deuda' => (float) ($proveedor->deuda ?? 0) + $saldo,
                        ]);
                }
                /*
                 * Registrar el pago en efectivo de la compra.
                 *
                 * Efectivo: descuenta el total.
                 * Crédito: no descuenta caja.
                 * Mixto: descuenta solamente el anticipo en efectivo.
                 */
                if ($efectivo > 0) {

                    $caja = DB::table('_saldocja')
                        ->where('id_local', $data['id_local'])
                        ->where('id_cajero', $data['id_responsable'])
                        ->lockForUpdate()
                        ->first();

                    if (!$caja) {
                        throw new \RuntimeException(
                            'No existe un registro de caja para este local y cajero. No se puede registrar el pago de la compra.'
                        );
                    }

                    $saldoAnterior = (float) ($caja->saldo ?? 0);

                    if ($saldoAnterior < $efectivo) {
                        throw new \RuntimeException(
                            'El saldo disponible en caja es insuficiente para pagar esta compra. Saldo disponible: ' .
                            number_format($saldoAnterior, 2, '.', '') .
                            ', importe requerido: ' .
                            number_format($efectivo, 2, '.', '')
                        );
                    }

                    $nuevoSaldo = round($saldoAnterior - $efectivo, 2);

                    // Actualizar el saldo acumulado de caja.
                    DB::table('_saldocja')
                        ->where('id', $caja->id)
                        ->update([
                            'egreso' => round(
                                (float) ($caja->egreso ?? 0) + $efectivo,
                                2
                            ),
                            'saldo' => $nuevoSaldo,
                        ]);

                    // Registrar el movimiento histórico de caja.
                    DB::table('_arqcaja')->insert([
                        'id_local' => $data['id_local'],
                        'id_cajero' => $data['id_responsable'],
                        'cliente' => mb_substr(
                            (string) $proveedor->nombre,
                            0,
                            150
                        ),
                        'id_transa' => $codigo,
                        'movto' => 'Compras',
                        'glosa' => $data['glosa'] ?? "Compra N° {$codigo}",
                        'doc_e' => 2,
                        'fecha' => $fecha,
                        'ingreso' => 0,
                        'egreso' => $efectivo,
                        'saldo' => $nuevoSaldo,
                        'moneda' => 1,
                        'estado' => 1,
                    ]);
                }    
                return DB::table('compras')
                    ->where('id', $compraId)
                    ->first();
            });

            return response()->json([
                'success' => true,
                'message' => 'Compra registrada correctamente.',
                'data' => $compra,
            ], 201);

        } catch (Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'No se pudo registrar la compra. Revise los datos y la configuración.',
            ], 422);
        }
    }
    
}
