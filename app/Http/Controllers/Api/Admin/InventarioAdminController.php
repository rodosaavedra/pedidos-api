<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = DB::table('inventario as i')
            ->join('productos as p', 'p.id', '=', 'i.id_producto')
            ->leftJoin('almacenes as a', 'a.id', '=', 'i.id_almacen')
            ->leftJoin('local as l', 'l.id', '=', 'i.id_local')
            ->select('i.*', 'p.codigo as producto_codigo', 'p.descripcion as producto_descripcion', 'p.precio_venta', 'a.nombre as almacen_nombre', 'l.nombre as local_nombre');
        foreach (['id_producto', 'id_almacen', 'id_local'] as $field) {
            if ($request->filled($field)) $q->where('i.'.$field, $request->integer($field));
        }
        if ($request->filled('buscar')) {
            $term = trim($request->input('buscar'));
            $q->where(function ($w) use ($term) { $w->where('p.codigo', 'like', "%{$term}%")->orWhere('p.descripcion', 'like', "%{$term}%"); });
        }
        return response()->json(['success' => true, 'data' => $q->orderByDesc('i.id')->paginate(min(max($request->integer('per_page', 20), 1), 100))]);
    }

    public function show(int $id): JsonResponse
    {
        $row = DB::table('inventario as i')->join('productos as p', 'p.id', '=', 'i.id_producto')->leftJoin('almacenes as a', 'a.id', '=', 'i.id_almacen')->leftJoin('local as l', 'l.id', '=', 'i.id_local')->where('i.id', $id)->select('i.*', 'p.codigo as producto_codigo', 'p.descripcion as producto_descripcion', 'a.nombre as almacen_nombre', 'l.nombre as local_nombre')->first();
        if (!$row) return response()->json(['success' => false, 'message' => 'Inventario no encontrado.'], 404);
        $row->reservado = (int) DB::table('pedido_reservas')->where('producto_id', $row->id_producto)->where('almacen_id', $row->id_almacen)->where('local_id', $row->id_local)->whereIn('estado', ['activa', 'confirmada'])->sum('cantidad');
        $row->disponible = (int) $row->stock - $row->reservado;
        return response()->json(['success' => true, 'data' => $row]);
    }

    public function buscarProductos(Request $request): JsonResponse
    {
        $term = trim($request->input('buscar', ''));
        if ($term === '') return response()->json(['success' => true, 'data' => []]);
        $rows = DB::table('productos')->where('estado', 1)->where(fn($q) => $q->where('codigo', 'like', "%{$term}%")->orWhere('descripcion', 'like', "%{$term}%"))->orderBy('descripcion')->limit(30)->get(['id', 'codigo', 'descripcion', 'precio_venta', 'stock', 'estado']);
        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function buscar(Request $request): JsonResponse
    {
        $term = trim($request->input('buscar', ''));
        if ($term === '') return response()->json(['success' => true, 'data' => []]);
        $q = DB::table('inventario as i')->join('productos as p', 'p.id', '=', 'i.id_producto')->where('p.estado', 1)->where(fn($w) => $w->where('p.codigo', 'like', "%{$term}%")->orWhere('p.descripcion', 'like', "%{$term}%"));
        foreach (['id_almacen', 'id_local'] as $field) if ($request->filled($field)) $q->where('i.'.$field, $request->integer($field));
        $rows = $q->select('i.*', 'p.codigo as producto_codigo', 'p.descripcion as producto_descripcion', 'p.precio_venta')->orderBy('p.descripcion')->limit(50)->get();
        foreach ($rows as $row) {
            $row->reservado = (int) DB::table('pedido_reservas')->where('producto_id', $row->id_producto)->where('almacen_id', $row->id_almacen)->where('local_id', $row->id_local)->whereIn('estado', ['activa', 'confirmada'])->sum('cantidad');
            $row->disponible = (int) $row->stock - $row->reservado;
        }
        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function ingreso(Request $request): JsonResponse { return $this->registrarMovimiento($request, 'INGRESO'); }
    public function egreso(Request $request): JsonResponse { return $this->registrarMovimiento($request, 'EGRESO'); }

    private function registrarMovimiento(Request $request, string $tipo): JsonResponse
    {
        $data = $request->validate([
            'id_almacen' => ['required', 'integer', 'exists:almacenes,id'],
            'id_local' => ['required', 'integer', 'exists:local,id'],
            'fecha' => ['nullable', 'date'], 'observacion' => ['nullable', 'string', 'max:1000'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.id_producto' => ['required', 'integer', 'exists:productos,id'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1'],
        ]);
        $userId = auth()->id();
        if (!$userId) return response()->json(['success' => false, 'message' => 'Usuario no autenticado.'], 401);
        $result = DB::transaction(function () use ($data, $tipo, $userId) {
            $codigo = ((int) DB::table('cab_kardex')->lockForUpdate()->max('codigo')) + 1;
            DB::table('cab_kardex')->insert(['codigo' => $codigo, 'id_respon' => $userId, 'id_almacen' => $data['id_almacen'], 'nrotrans_ini' => null, 'productos' => count($data['detalles']), 'fecha' => $data['fecha'] ?? now()->toDateString(), 'tipo_trans' => $tipo, 'motivo' => $tipo, 'glosa' => $data['observacion'] ?? null, 'estado' => 1]);
            $cabId = DB::getPdo()->lastInsertId();
            foreach ($data['detalles'] as $d) {
                $p = DB::table('productos')->where('id', $d['id_producto'])->first();
                if (!$p) throw ValidationException::withMessages(['detalles' => ['Producto no encontrado.']]);
                $inv = DB::table('inventario')->where('id_producto', $p->id)->where('id_almacen', $data['id_almacen'])->where('id_local', $data['id_local'])->lockForUpdate()->first();
                if (!$inv) {
                    if ($tipo === 'EGRESO') throw ValidationException::withMessages(['detalles' => ["No existe inventario para {$p->codigo} en la ubicación seleccionada."]]);
                    $invId = DB::table('inventario')->insertGetId(['id_local' => $data['id_local'], 'id_almacen' => $data['id_almacen'], 'id_producto' => $p->id, 'cod_producto' => $p->codigo, 'descripcion' => $p->descripcion, 'stock' => 0, 'estado' => 1, 'ventas' => 0, 'compras' => 0, 'fecha' => now()]);
                    $inv = DB::table('inventario')->where('id', $invId)->first();
                }
                $reservado = (int) DB::table('pedido_reservas')->where('producto_id', $p->id)->where('almacen_id', $data['id_almacen'])->where('local_id', $data['id_local'])->whereIn('estado', ['activa', 'confirmada'])->sum('cantidad');
                $stock = (int) $inv->stock;
                $qty = (int) $d['cantidad'];
                if ($tipo === 'EGRESO' && $qty > ($stock - $reservado)) throw ValidationException::withMessages(['detalles' => ["Stock disponible insuficiente para {$p->codigo}. Disponible: ".($stock - $reservado).'.']]);
                $newStock = $tipo === 'INGRESO' ? $stock + $qty : $stock - $qty;
                DB::table('inventario')->where('id', $inv->id)->update(['stock' => $newStock]);
                DB::table('kardex')->insert(['id_kardex' => $codigo, 'id_almacen' => $data['id_almacen'], 'id_producto' => $p->id, 'cod_producto' => $p->codigo, 'descripcion' => $p->descripcion, 'codigo' => $codigo, 'fecha' => $data['fecha'] ?? now()->toDateString(), 'movto' => $tipo, 'ingreso' => $tipo === 'INGRESO' ? $qty : 0, 'egreso' => $tipo === 'EGRESO' ? $qty : 0, 'saldo' => $newStock, 'estado' => 1]);
            }
            return DB::table('cab_kardex')->where('id', $cabId)->first();
        });
        return response()->json(['success' => true, 'message' => strtolower($tipo).' registrado correctamente.', 'data' => $result], 201);
    }

    public function kardex(int $id): JsonResponse
    {
        $cab = DB::table('cab_kardex')->where('id', $id)->first();
        if (!$cab) return response()->json(['success' => false, 'message' => 'Movimiento Kardex no encontrado.'], 404);
        $cab->detalles = DB::table('kardex')->where('id_kardex', $cab->codigo)->where('codigo', $cab->codigo)->get();
        return response()->json(['success' => true, 'data' => $cab]);
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['motivo_anulacion' => ['required', 'string', 'max:255']]);
        return response()->json(['success' => false, 'message' => 'La estructura de bdfriccion no contiene campos de auditoría de anulación en cab_kardex. Para preservar el historial, la anulación debe implementarse como movimiento compensatorio de Kardex.'], 422);
    }
}
