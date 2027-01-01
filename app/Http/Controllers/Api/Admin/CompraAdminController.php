<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarCompraRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
        if ($request->filled('desde')) $query->whereDate('c.fecha', '>=', $request->input('desde'));
        if ($request->filled('hasta')) $query->whereDate('c.fecha', '<=', $request->input('hasta'));

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('c.fecha')->orderByDesc('c.codigo')
                ->paginate(min(max($request->integer('per_page', 50), 1), 100)),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $compra = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'p.id', '=', 'c.id_proveedor')
            ->where('c.id', $id)->select('c.*', 'p.nombre as proveedor')->first();

        if (!$compra) return response()->json(['success' => false, 'message' => 'Compra no encontrada.'], 404);

        $compra->detalles = DB::table('dllecompras')->where('id_compra', $id)->where('estado', 1)->get();

        return response()->json(['success' => true, 'data' => $compra]);
    }

    public function store(RegistrarCompraRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $compra = DB::transaction(function () use ($data) {
                $codigo = $data['codigo'] ?? ((int) DB::table('compras')->lockForUpdate()->max('codigo') + 1);
                if (DB::table('compras')->where('codigo', $codigo)->exists()) {
                    throw new \RuntimeException('El código de compra ya existe.');
                }

                $total = (float) $data['total'];
                $anticipo = ($data['metodo_pago'] ?? '') === 'Efectivo' ? $total : 0;
                $saldo = max(0, $total - $anticipo);
                $nowDate = now()->toDateString();

                $compraId = DB::table('compras')->insertGetId([
                    'codigo' => $codigo,
                    'id_proveedor' => $data['id_proveedor'],
                    'id_usuario' => $data['id_responsable'],
                    'productos' => json_encode($data['productos_detalle'], JSON_UNESCAPED_UNICODE),
                    'impuesto' => $data['impuesto'] ?? 0,
                    'neto' => $data['neto'] ?? $total,
                    'total' => $total,
                    'metodo_pago' => $data['metodo_pago'],
                    'fecha' => $nowDate,
                    'id_local' => $data['id_local'],
                    'id_almacen' => $data['id_almacen'],
                    'pagado' => $saldo <= 0 ? 1 : 0,
                    'estado' => 1,
                    'glosa' => $data['glosa'] ?? null,
                    'descuento' => $data['descuento'] ?? 0,
                    'desc_porc' => $data['desc_porc'] ?? 0,
                    'anticipo' => $anticipo,
                    'saldo' => $saldo,
                    'fecharemi' => $data['fecharemi'] ?? null,
                    'notaremi' => $data['notaremi'],
                    'contacto' => $data['contacto'],
                ]);

                $kardexCode = (int) DB::table('cab_kardex')->lockForUpdate()->max('codigo') + 1;
                DB::table('cab_kardex')->insert([
                    'codigo' => $kardexCode, 'id_respon' => $data['id_responsable'],
                    'id_almacen' => $data['id_almacen'], 'nrotrans_ini' => $codigo,
                    'productos' => json_encode($data['productos_detalle'], JSON_UNESCAPED_UNICODE),
                    'fecha' => $nowDate, 'tipo_trans' => 'Compra', 'motivo' => 'Compra',
                    'glosa' => $data['glosa'] ?? null, 'estado' => 1,
                ]);

                foreach ($data['productos_detalle'] as $line) {
                    $productId = (int) $line['id'];
                    $product = DB::table('productos')->where('id', $productId)->lockForUpdate()->first();
                    if (!$product) throw new \RuntimeException("Producto $productId no existe.");

                    $qty = (int) $line['cantidad'];
                    $price = (float) ($line['precio_compra'] ?? $line['precio'] ?? 0);
                    $discount = (float) ($line['descuento'] ?? 0);
                    $lineTotal = (float) ($line['totalDesc'] ?? $line['total'] ?? max(0, $qty * $price - $discount));
                    $inventory = DB::table('inventario')->where([
                        'id_local' => $data['id_local'], 'id_almacen' => $data['id_almacen'],
                        'id_producto' => $productId,
                    ])->lockForUpdate()->first();

                    if ($inventory) {
                        $newStock = (int) $inventory->stock + $qty;
                        DB::table('inventario')->where('id', $inventory->id)->update([
                            'stock' => $newStock, 'compras' => (int) ($inventory->compras ?? 0) + $qty,
                            'cod_producto' => $line['codigo'] ?? $product->codigo,
                            'descripcion' => $line['descripcion'], 'estado' => 1, 'fecha' => now(),
                        ]);
                    } else {
                        $newStock = $qty;
                        DB::table('inventario')->insert([
                            'id_local' => $data['id_local'], 'id_almacen' => $data['id_almacen'],
                            'id_producto' => $productId, 'cod_producto' => $line['codigo'] ?? $product->codigo,
                            'descripcion' => $line['descripcion'], 'stock' => $qty, 'estado' => 1,
                            'ventas' => 0, 'compras' => $qty, 'fecha' => now(),
                        ]);
                    }

                    DB::table('dllecompras')->insert([
                        'id_compra' => $compraId, 'id_dlle' => $productId, 'id_producto' => (string) $productId,
                        'descripcion' => $line['descripcion'], 'cantidad' => $qty, 'saldo_inv' => $newStock,
                        'pre_uni' => $price, 'descuento' => $discount,
                        'importe' => (float) ($line['importe'] ?? $qty * $price),
                        'total' => $lineTotal, 'desc_total' => $discount, 'estado' => 1,
                    ]);

                    DB::table('kardex')->insert([
                        'id_kardex' => $kardexCode, 'id_almacen' => $data['id_almacen'],
                        'id_producto' => $productId, 'cod_producto' => $line['codigo'] ?? $product->codigo,
                        'descripcion' => $line['descripcion'], 'codigo' => $codigo, 'fecha' => $nowDate,
                        'movto' => 'Compra', 'ingreso' => $qty, 'egreso' => 0, 'saldo' => $newStock, 'estado' => 1,
                    ]);

                    if (isset($line['precio_compra'])) {
                        DB::table('productos')->where('id', $productId)->update(['precio_compra' => $price]);
                    }
                }

                return DB::table('compras')->where('id', $compraId)->first();
            });

            return response()->json(['success' => true, 'message' => 'Compra registrada correctamente.', 'data' => $compra], 201);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo registrar la compra. Revise los datos y la configuración.'], 422);
        }
    }
}
