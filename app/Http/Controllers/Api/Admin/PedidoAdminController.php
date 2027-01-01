<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;

class PedidoAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('pedidos');
        if ($request->filled('estado')) $query->where('estado', strtolower($request->string('estado')->toString()));
        if ($request->filled('buscar')) {
            $buscar = trim($request->string('buscar')->toString());
            $query->where(function ($q) use ($buscar) {
                $q->where('nombre_cliente', 'like', "%{$buscar}%")
                  ->orWhere('celular_whatsapp', 'like', "%{$buscar}%");
            });
        }
        if ($request->filled('fecha_desde')) $query->whereDate('fecha_pedido', '>=', $request->input('fecha_desde'));
        if ($request->filled('fecha_hasta')) $query->whereDate('fecha_pedido', '<=', $request->input('fecha_hasta'));
        $pedidos = $query->orderByDesc('fecha_pedido')->paginate(min(max($request->integer('per_page', 20), 1), 100));
        $pedidos->getCollection()->transform(fn ($pedido) => $this->cargarPedido($pedido->id));
        return response()->json(['success' => true, 'data' => $pedidos]);
    }

    public function indexReserva(Request $request): JsonResponse
    {
        $query = DB::table('pedido_reservas as pr')
            ->join('pedidos as p', 'p.id', '=', 'pr.pedido_id')
            ->leftJoin('productos as prod', 'prod.id', '=', 'pr.producto_id')
            ->leftJoin('almacenes as a', 'a.id', '=', 'pr.almacen_id')
            ->leftJoin('local as l', 'l.id', '=', 'pr.local_id')
            ->leftJoin('vendedores as v', 'v.id', '=', 'pr.vendedor_id')
            ->where('pr.estado', 'activa')
            ->select('pr.*', 'p.nombre_cliente', 'p.celular_whatsapp', 'prod.codigo', 'prod.descripcion as producto', 'a.nombre as almacen', 'l.nombre as local', 'v.nombre as vendedor');
        if ($request->filled('q')) {
            $q = trim($request->string('q')->toString());
            $query->where(function ($sub) use ($q) {
                if (ctype_digit($q)) $sub->where('p.id', (int) $q)->orWhere('p.nombre_cliente', 'like', "%{$q}%");
                else $sub->where('p.nombre_cliente', 'like', "%{$q}%");
                $sub->orWhere('p.celular_whatsapp', 'like', "%{$q}%");
            });
        }
        return response()->json(['success' => true, 'data' => $query->orderByDesc('pr.pedido_id')->paginate(20)]);
    }

    public function show(int $id): JsonResponse
    {
        if (!DB::table('pedidos')->where('id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
        }
        return response()->json(['success' => true, 'data' => $this->cargarPedido($id)]);
    }

    public function actualizarEstado(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate(['estado' => 'required|in:pendiente,confirmado,preparando,listo,entregado,cancelado']);
        $estado = strtolower($datos['estado']);
        if (in_array($estado, ['confirmado', 'entregado', 'cancelado'], true)) {
            throw ValidationException::withMessages(['estado' => ['Use la operación específica de confirmar, entregar o cancelar el pedido.']]);
        }
        $actualizado = DB::table('pedidos')->where('id', $id)->whereIn('estado', ['confirmado', 'preparando', 'listo'])->update(['estado' => $estado]);
        if (!$actualizado) {
            if (!DB::table('pedidos')->where('id', $id)->exists()) return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            throw ValidationException::withMessages(['estado' => ['El estado intermedio solo puede actualizarse en pedidos confirmados, preparando o listos.']]);
        }
        return response()->json(['success' => true, 'message' => 'Estado actualizado.', 'data' => $this->cargarPedido($id)]);
    }

    public function disponibilidad(int $id): JsonResponse
    {
        $pedido = DB::table('pedidos')->where('id', $id)->first();
        if (!$pedido) return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
        $detalles = DB::table('detalle_pedidos')->where('pedido_id', $id)->get();
        $productos = $detalles->map(function ($detalle) use ($id) {
            $reservadoPedido = DB::table('pedido_reservas')->where('pedido_id', $id)->where('producto_id', $detalle->producto_id)->where('estado', 'activa')->sum('cantidad');
            $inventarios = DB::table('inventario as i')
                ->leftJoin('almacenes as a', 'a.id', '=', 'i.id_almacen')
                ->leftJoin('local as l', 'l.id', '=', 'i.id_local')
                ->where('i.id_producto', $detalle->producto_id)->where('i.estado', 1)
                ->select('i.id as inventario_id', 'i.id_producto as producto_id', 'i.id_almacen as almacen_id', 'a.nombre as almacen', 'i.id_local as local_id', 'i.stock')
                ->get()->map(function ($inv) {
                    $reservado = (float) DB::table('pedido_reservas')->where('producto_id', $inv->producto_id)->where('almacen_id', $inv->almacen_id)->where('local_id', $inv->local_id)->where('estado', 'activa')->sum('cantidad');
                    $inv->reservado = $reservado;
                    $inv->disponible = max(0, (float) $inv->stock - $reservado);
                    return $inv;
                });
            return ['detalle_id' => $detalle->id, 'producto_id' => $detalle->producto_id, 'codigo' => $detalle->codigo_producto, 'nombre' => $detalle->descripcion_producto, 'cantidad_pedido' => (float) $detalle->cantidad, 'cantidad_reservada' => (float) $reservadoPedido, 'cantidad_faltante' => max(0, (float) $detalle->cantidad - (float) $reservadoPedido), 'almacenes' => $inventarios];
        });
        return response()->json(['success' => true, 'data' => ['pedido_id' => $id, 'estado' => $pedido->estado, 'productos' => $productos]]);
    }

    public function confirmar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'vendedor_id' => 'required|integer|exists:vendedores,id',
            'reservas' => 'required|array|min:1',
            'reservas.*.detalle_id' => 'required|integer',
            'reservas.*.inventario_id' => 'required|integer|exists:inventario,id',
            'reservas.*.cantidad' => 'required|numeric|gt:0',
        ]);
        return DB::transaction(function () use ($id, $datos) {
            $pedido = DB::table('pedidos')->where('id', $id)->lockForUpdate()->first();
            if (!$pedido) return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            if ($pedido->estado !== 'pendiente') throw ValidationException::withMessages(['estado' => ['Solo se pueden confirmar pedidos pendientes.']]);
            $detalles = DB::table('detalle_pedidos')->where('pedido_id', $id)->get()->keyBy('id');
            if ($detalles->isEmpty()) throw ValidationException::withMessages(['pedido' => ['El pedido no contiene detalles.']]);
            $reservas = collect($datos['reservas']);
            if ($reservas->pluck('detalle_id')->diff($detalles->keys())->isNotEmpty()) throw ValidationException::withMessages(['reservas' => ['Hay detalles que no pertenecen al pedido.']]);
            foreach ($detalles as $detalleId => $detalle) {
                $cantidad = (float) $reservas->where('detalle_id', $detalleId)->sum('cantidad');
                if (abs($cantidad - (float) $detalle->cantidad) > 0.0001) throw ValidationException::withMessages(['reservas' => ["La cantidad asignada para {$detalle->descripcion_producto} debe ser {$detalle->cantidad}."]]);
            }
            foreach ($reservas as $item) {
                $detalle = $detalles->get($item['detalle_id']);
                $inv = DB::table('inventario')->where('id', $item['inventario_id'])->lockForUpdate()->first();
                if (!$inv || (int) $inv->id_producto !== (int) $detalle->producto_id || (int) $inv->estado !== 1) throw ValidationException::withMessages(['inventario' => ['El inventario seleccionado no corresponde al producto o está inactivo.']]);
                $reservado = (float) DB::table('pedido_reservas')->where('producto_id', $inv->id_producto)->where('almacen_id', $inv->id_almacen)->where('local_id', $inv->id_local)->where('estado', 'activa')->sum('cantidad');
                $disponible = (float) $inv->stock - $reservado;
                if ((float) $item['cantidad'] > $disponible) throw ValidationException::withMessages(['inventario' => ["Stock insuficiente para {$detalle->descripcion_producto}. Disponible: {$disponible}."]]);
                DB::table('pedido_reservas')->insert(['pedido_id' => $id, 'producto_id' => $inv->id_producto, 'almacen_id' => $inv->id_almacen, 'local_id' => $inv->id_local, 'vendedor_id' => $datos['vendedor_id'], 'cantidad' => $item['cantidad'], 'estado' => 'activa', 'generado' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('pedidos')->where('id', $id)->update(['vendedor_id' => $datos['vendedor_id'], 'estado' => 'confirmado', 'updated_at' => now()]);
            return response()->json(['success' => true, 'message' => 'Pedido confirmado y stock reservado sin descontarlo.', 'data' => $this->cargarPedido($id)]);
        });
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate(['motivo' => 'nullable|string|max:255']);
        return DB::transaction(function () use ($id, $datos) {
            $pedido = DB::table('pedidos')->where('id', $id)->lockForUpdate()->first();
            if (!$pedido) return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            if (in_array($pedido->estado, ['entregado', 'cancelado'], true)) throw ValidationException::withMessages(['estado' => ['El pedido no puede cancelarse en su estado actual.']]);
            DB::table('pedido_reservas')->where('pedido_id', $id)->where('estado', 'activa')->update(['estado' => 'liberada', 'updated_at' => now()]);
            $observaciones = $pedido->observaciones;
            if (!empty($datos['motivo'])) $observaciones = trim(($observaciones ? $observaciones . "\n" : '') . 'Cancelado: ' . $datos['motivo']);
            DB::table('pedidos')->where('id', $id)->update(['estado' => 'cancelado', 'observaciones' => $observaciones, 'updated_at' => now()]);
            return response()->json(['success' => true, 'message' => 'Pedido cancelado; sus reservas fueron liberadas.', 'data' => $this->cargarPedido($id)]);
        });
    }

    public function entregar(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($id) {
            $pedido = DB::table('pedidos')->where('id', $id)->lockForUpdate()->first();
            if (!$pedido) return response()->json(['success' => false, 'message' => 'Pedido no encontrado.'], 404);
            if ($pedido->estado !== 'listo') throw ValidationException::withMessages(['estado' => ['Solo se pueden entregar pedidos en estado listo.']]);
            $reservas = DB::table('pedido_reservas')->where('pedido_id', $id)->where('estado', 'activa')->lockForUpdate()->get();
            if ($reservas->isEmpty()) throw ValidationException::withMessages(['reservas' => ['El pedido no tiene reservas activas.']]);
            $codigo = (int) DB::table('cab_kardex')->lockForUpdate()->max('codigo') + 1;
            $totalProductos = $reservas->count();
            DB::table('cab_kardex')->insert(['codigo' => $codigo, 'id_respon' => auth()->id() ?? 0, 'id_almacen' => $reservas->first()->almacen_id, 'nrotrans_ini' => $codigo, 'productos' => $totalProductos, 'fecha' => now(), 'tipo_trans' => 'EGRESO', 'motivo' => 'ENTREGA PEDIDO', 'glosa' => 'Entrega pedido #' . $id, 'estado' => 1]);
            foreach ($reservas as $reserva) {
                $inv = DB::table('inventario')->where('id_producto', $reserva->producto_id)->where('id_almacen', $reserva->almacen_id)->where('id_local', $reserva->local_id)->where('estado', 1)->lockForUpdate()->first();
                if (!$inv || (float) $inv->stock < (float) $reserva->cantidad) throw ValidationException::withMessages(['inventario' => ['No existe stock suficiente para completar la entrega.']]);
                $stockNuevo = (float) $inv->stock - (float) $reserva->cantidad;
                DB::table('inventario')->where('id', $inv->id)->update(['stock' => $stockNuevo, 'fecha' => now()]);
                $producto = DB::table('productos')->where('id', $reserva->producto_id)->first();
                DB::table('kardex')->insert(['id_kardex' => $codigo, 'id_almacen' => $reserva->almacen_id, 'id_producto' => $reserva->producto_id, 'cod_producto' => $producto->codigo ?? '', 'descripcion' => $producto->descripcion ?? '', 'codigo' => $codigo, 'fecha' => now(), 'movto' => 'ENTREGA PEDIDO #' . $id, 'ingreso' => 0, 'egreso' => $reserva->cantidad, 'saldo' => $stockNuevo, 'estado' => 1]);
                DB::table('pedido_reservas')->where('id', $reserva->id)->update(['estado' => 'confirmada', 'updated_at' => now()]);
            }
            DB::table('pedidos')->where('id', $id)->update(['estado' => 'entregado', 'vendido_at' => now(), 'updated_at' => now()]);
            return response()->json(['success' => true, 'message' => 'Pedido entregado. Se descontó el stock y se registró el movimiento en Kardex.', 'data' => $this->cargarPedido($id)]);
        });
    }

    private function cargarPedido(int $id): array
    {
        $pedido = (array) DB::table('pedidos')->where('id', $id)->first();
        $pedido['detalles'] = DB::table('detalle_pedidos as d')->leftJoin('productos as p', 'p.id', '=', 'd.producto_id')->where('d.pedido_id', $id)->select('d.*', 'p.imagen')->get()->all();
        $pedido['reservas'] = DB::table('pedido_reservas as r')->leftJoin('productos as p', 'p.id', '=', 'r.producto_id')->leftJoin('almacenes as a', 'a.id', '=', 'r.almacen_id')->leftJoin('local as l', 'l.id', '=', 'r.local_id')->leftJoin('vendedores as v', 'v.id', '=', 'r.vendedor_id')->where('r.pedido_id', $id)->select('r.*', 'p.codigo', 'p.descripcion as producto', 'a.nombre as almacen', 'l.nombre as local', 'v.nombre as vendedor')->get()->all();
        return $pedido;
    }
}
