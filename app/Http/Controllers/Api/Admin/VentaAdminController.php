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
            if ($request->filled($field)) $query->where("v.$field", $request->input($field));
        }
        if ($request->filled('desde')) $query->whereDate('v.fecha', '>=', $request->input('desde'));
        if ($request->filled('hasta')) $query->whereDate('v.fecha', '<=', $request->input('hasta'));

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('v.fecha')->orderByDesc('v.codigo')
                ->paginate(min(max($request->integer('per_page', 50), 1), 100)),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $venta = DB::table('ventas as v')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.id_cliente')
            ->leftJoin('vendedores as ven', 'ven.id', '=', 'v.id_vendedor')
            ->where('v.id', $id)->select('v.*', 'c.nombre as cliente', 'ven.nombre as vendedor')->first();

        if (!$venta) return response()->json(['success' => false, 'message' => 'Venta no encontrada.'], 404);
        $venta->detalles = DB::table('dlleventas')->where('id_venta', $id)->where('estado', 1)->get();

        return response()->json(['success' => true, 'data' => $venta]);
    }

    public function store(RegistrarVentaRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $venta = DB::transaction(function () use ($data) {
                $codigo = $data['codigo'] ?? ((int) DB::table('ventas')->lockForUpdate()->max('codigo') + 1);
                if (DB::table('ventas')->where('codigo', $codigo)->exists()) {
                    throw new \RuntimeException('El código de venta ya existe.');
                }

                $total = (float) $data['total'];
                $anticipo = ($data['metodo_pago'] ?? '') === 'Efectivo' ? $total : 0;
                $saldo = max(0, $total - $anticipo);
                $nowDate = now()->toDateString();

                $ventaId = DB::table('ventas')->insertGetId([
                    'codigo' => $codigo, 'id_cliente' => $data['id_cliente'],
                    'id_vendedor' => $data['id_vendedor'],
                    'productos' => json_encode($data['productos_detalle'], JSON_UNESCAPED_UNICODE),
                    'impuesto' => $data['impuesto'] ?? 0, 'neto' => $data['neto'],
                    'total' => $total, 'metodo_pago' => $data['metodo_pago'], 'fecha' => $nowDate,
                    'id_local' => $data['id_local'], 'id_almacen' => $data['id_almacen'],
                    'anticipo' => $anticipo, 'saldo' => $saldo, 'pagado' => $saldo <= 0 ? 1 : 0,
                    'estado' => 1, 'glosa' => $data['glosa'] ?? null,
                    'descuento' => $data['valor_descuento'] ?? 0,
                    'desc_porc' => ($data['forma_descuento'] ?? '') === 'Porcentaje' ? ($data['valor_descuento'] ?? 0) : 0,
                    'lista' => $data['lista'] ?? null, 'dif' => 0, 'entregado' => 1,
                    'estado_pago' => $saldo <= 0 ? 'Pagado' : 'Pendiente',
                ]);

                $kardexCode = (int) DB::table('cab_kardex')->lockForUpdate()->max('codigo') + 1;
                DB::table('cab_kardex')->insert([
                    'codigo' => $kardexCode, 'id_respon' => $data['id_usuario'],
                    'id_almacen' => $data['id_almacen'], 'nrotrans_ini' => $codigo,
                    'productos' => json_encode($data['productos_detalle'], JSON_UNESCAPED_UNICODE),
                    'fecha' => $nowDate, 'tipo_trans' => 'Venta', 'motivo' => 'Venta',
                    'glosa' => $data['glosa'] ?? null, 'estado' => 1,
                ]);

                foreach ($data['productos_detalle'] as $line) {
                    $productId = (int) $line['id'];
                    $product = DB::table('productos')->where('id', $productId)->lockForUpdate()->first();
                    if (!$product) throw new \RuntimeException("Producto $productId no existe.");
                    $qty = (int) $line['cantidad'];

                    $inventory = DB::table('inventario')->where([
                        'id_local' => $data['id_local'], 'id_almacen' => $data['id_almacen'],
                        'id_producto' => $productId, 'estado' => 1,
                    ])->lockForUpdate()->first();

                    if (!$inventory || (int) $inventory->stock < $qty) {
                        throw new \RuntimeException("Stock insuficiente para el producto {$line['descripcion']}.");
                    }

                    $newStock = (int) $inventory->stock - $qty;
                    DB::table('inventario')->where('id', $inventory->id)->update([
                        'stock' => $newStock, 'ventas' => (int) ($inventory->ventas ?? 0) + $qty, 'fecha' => now(),
                    ]);

                    $price = (float) $line['precio'];
                    $discount = (float) ($line['descuento'] ?? 0);
                    $lineTotal = (float) ($line['totalDesc'] ?? $line['total'] ?? max(0, $qty * $price - $discount));

                    DB::table('dlleventas')->insert([
                        'id_venta' => $ventaId, 'id_dlle' => $productId, 'id_producto' => (string) $productId,
                        'descripcion' => $line['descripcion'], 'cantidad' => $qty, 'saldo_inv' => $newStock,
                        'pre_uni' => $price, 'descuento' => $discount,
                        'importe' => (float) ($line['importe'] ?? $qty * $price),
                        'total' => $lineTotal, 'desc_total' => $discount, 'estado' => 1,
                    ]);

                    DB::table('kardex')->insert([
                        'id_kardex' => $kardexCode, 'id_almacen' => $data['id_almacen'],
                        'id_producto' => $productId, 'cod_producto' => $line['codigo'] ?? $product->codigo,
                        'descripcion' => $line['descripcion'], 'codigo' => $codigo, 'fecha' => $nowDate,
                        'movto' => 'Venta', 'ingreso' => 0, 'egreso' => $qty, 'saldo' => $newStock, 'estado' => 1,
                    ]);
                }

                return DB::table('ventas')->where('id', $ventaId)->first();
            });

            return response()->json(['success' => true, 'message' => 'Venta registrada correctamente.', 'data' => $venta], 201);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo registrar la venta. Revise los datos y la configuración.'], 422);
        }
    }
}
