<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PedidoAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['nullable', 'in:pendiente,confirmado,preparando,listo,entregado,cancelado'],
            'buscar' => ['nullable', 'string', 'max:150'],
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date', 'after_or_equal:fecha_desde'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DB::table('pedidos');

        if (!empty($datos['estado'])) {
            $query->where('estado', $datos['estado']);
        }

        if (!empty($datos['buscar'])) {
            $buscar = trim($datos['buscar']);

            $query->where(function ($q) use ($buscar) {
                $q->where('nombre_cliente', 'like', "%{$buscar}%")
                    ->orWhere('celular_whatsapp', 'like', "%{$buscar}%");
            });
        }

        if (!empty($datos['fecha_desde'])) {
            $query->whereDate('fecha_pedido', '>=', $datos['fecha_desde']);
        }

        if (!empty($datos['fecha_hasta'])) {
            $query->whereDate('fecha_pedido', '<=', $datos['fecha_hasta']);
        }

        $pedidos = $query
            ->orderByDesc('fecha_pedido')
            ->paginate($datos['per_page'] ?? 20);

        $pedidos->getCollection()->transform(
            fn ($pedido) => $this->cargarPedido($pedido->id)
        );

        return response()->json([
            'success' => true,
            'data' => $pedidos,
        ]);
    }

    public function indexReserva(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $query = DB::table('pedido_reservas as pr')
            ->join('pedidos as p', 'p.id', '=', 'pr.pedido_id')
            ->leftJoin('productos as prod', 'prod.id', '=', 'pr.producto_id')
            ->leftJoin('almacenes as a', 'a.id', '=', 'pr.almacen_id')
            ->leftJoin('local as l', 'l.id', '=', 'pr.local_id')
            ->leftJoin('vendedores as v', 'v.id', '=', 'pr.vendedor_id')
            ->where('pr.estado', 'activa')
            ->select(
                'pr.*',
                'p.nombre_cliente',
                'p.celular_whatsapp',
                'prod.codigo',
                'prod.descripcion as producto',
                'a.nombre as almacen',
                'l.nombre as local',
                'v.nombre as vendedor'
            );

        if (!empty($datos['q'])) {
            $buscar = trim($datos['q']);

            $query->where(function ($sub) use ($buscar) {
                if (ctype_digit($buscar)) {
                    $sub->where('p.id', (int) $buscar)
                        ->orWhere('p.nombre_cliente', 'like', "%{$buscar}%");
                } else {
                    $sub->where('p.nombre_cliente', 'like', "%{$buscar}%");
                }

                $sub->orWhere('p.celular_whatsapp', 'like', "%{$buscar}%");
            });
        }

        return response()->json([
            'success' => true,
            'data' => $query
                ->orderByDesc('pr.pedido_id')
                ->paginate(20),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        if (!DB::table('pedidos')->where('id', $id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Pedido no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->cargarPedido($id),
        ]);
    }

    public function actualizarEstado(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'estado' => [
                'required',
                'in:pendiente,confirmado,preparando,listo,entregado,cancelado'
            ],
        ]);

        $pedido = DB::table('pedidos')->where('id', $id)->first();

        if (!$pedido) {
            return response()->json([
                'success' => false,
                'message' => 'Pedido no encontrado.',
            ], 404);
        }

        $transiciones = [
            'confirmado' => ['preparando'],
            'preparando' => ['listo'],
        ];

        $nuevoEstado = $datos['estado'];

        if ($nuevoEstado === $pedido->estado) {
            return response()->json([
                'success' => true,
                'message' => 'El pedido ya se encuentra en ese estado.',
                'data' => $this->cargarPedido($id),
            ]);
        }

        if (!in_array(
            $nuevoEstado,
            $transiciones[$pedido->estado] ?? [],
            true
        )) {
            throw ValidationException::withMessages([
                'estado' => [
                    'Transición no permitida. El pedido debe seguir el flujo de confirmación, preparación y listo.'
                ],
            ]);
        }

        DB::table('pedidos')->where('id', $id)->update([
            'estado' => $nuevoEstado,
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Estado actualizado.',
            'data' => $this->cargarPedido($id),
        ]);
    }

    public function disponibilidad(int $id): JsonResponse
    {
        $pedido = DB::table('pedidos')->where('id', $id)->first();

        if (!$pedido) {
            return response()->json([
                'success' => false,
                'message' => 'Pedido no encontrado.',
            ], 404);
        }

        $detalles = DB::table('detalle_pedidos as d')
            ->leftJoin('productos as p', 'p.id', '=', 'd.producto_id')
            ->where('d.pedido_id', $id)
            ->select('d.*', 'p.sin_inv')
            ->get();

        $productos = $detalles->map(function ($detalle) use ($id) {
            $sinInventario = (int) ($detalle->sin_inv ?? 0) === 1;

            if ($sinInventario) {
                return [
                    'detalle_id' => $detalle->id,
                    'producto_id' => $detalle->producto_id,
                    'codigo' => $detalle->codigo_producto,
                    'nombre' => $detalle->descripcion_producto,
                    'cantidad_pedido' => (int) $detalle->cantidad,
                    'sin_inv' => true,
                    'cantidad_reservada' => 0,
                    'cantidad_faltante' => 0,
                    'almacenes' => [],
                ];
            }

            $reservadoPedido = DB::table('pedido_reservas')
                ->where('pedido_id', $id)
                ->where('producto_id', $detalle->producto_id)
                ->where('estado', 'activa')
                ->sum('cantidad');

            $inventarios = DB::table('inventario as i')
                ->leftJoin('almacenes as a', 'a.id', '=', 'i.id_almacen')
                ->where('i.id_producto', $detalle->producto_id)
                ->where('i.estado', 1)
                ->where(function ($q) {
                    $q->whereNull('i.sin_inv')
                        ->orWhere('i.sin_inv', '!=', 1);
                })
                ->select(
                    'i.id as inventario_id',
                    'i.id_producto as producto_id',
                    'i.id_almacen as almacen_id',
                    'a.nombre as almacen',
                    'i.id_local as local_id',
                    'i.stock'
                )
                ->get()
                ->map(function ($inv) {
                    $reservado = DB::table('pedido_reservas')
                        ->where('producto_id', $inv->producto_id)
                        ->where('almacen_id', $inv->almacen_id)
                        ->where('local_id', $inv->local_id)
                        ->where('estado', 'activa')
                        ->sum('cantidad');

                    $inv->reservado = (int) $reservado;
                    $inv->disponible = max(
                        0,
                        (int) $inv->stock - (int) $reservado
                    );

                    return $inv;
                });

            return [
                'detalle_id' => $detalle->id,
                'producto_id' => $detalle->producto_id,
                'codigo' => $detalle->codigo_producto,
                'nombre' => $detalle->descripcion_producto,
                'cantidad_pedido' => (int) $detalle->cantidad,
                'sin_inv' => false,
                'cantidad_reservada' => (int) $reservadoPedido,
                'cantidad_faltante' => max(
                    0,
                    (int) $detalle->cantidad - (int) $reservadoPedido
                ),
                'almacenes' => $inventarios,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'pedido_id' => $id,
                'estado' => $pedido->estado,
                'productos' => $productos,
            ],
        ]);
    }

    public function confirmar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'vendedor_id' => [
                'required',
                'integer',
                'exists:vendedores,id'
            ],
            'reservas' => ['present', 'array'],
            'reservas.*.detalle_id' => ['required', 'integer'],
            'reservas.*.inventario_id' => [
                'required',
                'integer',
                'exists:inventario,id'
            ],
            'reservas.*.cantidad' => [
                'required',
                'integer',
                'min:1'
            ],
        ]);

        return DB::transaction(function () use ($id, $datos) {
            $pedido = DB::table('pedidos')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado.',
                ], 404);
            }

            if ($pedido->estado !== 'pendiente') {
                throw ValidationException::withMessages([
                    'estado' => ['Solo se pueden confirmar pedidos pendientes.'],
                ]);
            }

            $detalles = DB::table('detalle_pedidos as d')
                ->join('productos as p', 'p.id', '=', 'd.producto_id')
                ->where('d.pedido_id', $id)
                ->select('d.*', 'p.sin_inv', 'p.estado as producto_estado')
                ->get()
                ->keyBy('id');

            if ($detalles->isEmpty()) {
                throw ValidationException::withMessages([
                    'pedido' => ['El pedido no contiene detalles.'],
                ]);
            }

            // Impedir reservas activas previas que puedan duplicar la confirmación.
            $reservasExistentes = DB::table('pedido_reservas')
                ->where('pedido_id', $id)
                ->where('estado', 'activa')
                ->exists();

            if ($reservasExistentes) {
                throw ValidationException::withMessages([
                    'reservas' => ['El pedido ya tiene reservas activas.'],
                ]);
            }

            $reservas = collect($datos['reservas']);

            // No permitir que se envíe dos veces el mismo detalle e inventario.
            $duplicadas = $reservas
                ->groupBy(fn ($item) =>
                    $item['detalle_id'] . '-' . $item['inventario_id']
                )
                ->filter(fn ($grupo) => $grupo->count() > 1);

            if ($duplicadas->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'reservas' => ['Hay asignaciones duplicadas para un mismo detalle e inventario.'],
                ]);
            }

            foreach ($reservas as $item) {
                if (!$detalles->has($item['detalle_id'])) {
                    throw ValidationException::withMessages([
                        'reservas' => ['Hay detalles que no pertenecen al pedido.'],
                    ]);
                }

                $detalle = $detalles->get($item['detalle_id']);

                if ((int) ($detalle->sin_inv ?? 0) === 1) {
                    throw ValidationException::withMessages([
                        'reservas' => [
                            "El producto {$detalle->descripcion_producto} no maneja inventario y no debe reservarse."
                        ],
                    ]);
                }
            }

            foreach ($detalles as $detalleId => $detalle) {
                if ((int) $detalle->producto_estado !== 1) {
                    throw ValidationException::withMessages([
                        'productos' => [
                            "El producto {$detalle->descripcion_producto} está inactivo."
                        ],
                    ]);
                }

                // Los productos sin inventario no necesitan asignación de almacén.
                if ((int) ($detalle->sin_inv ?? 0) === 1) {
                    continue;
                }

                $cantidadAsignada = (int) $reservas
                    ->where('detalle_id', $detalleId)
                    ->sum('cantidad');

                if ($cantidadAsignada !== (int) $detalle->cantidad) {
                    throw ValidationException::withMessages([
                        'reservas' => [
                            "La cantidad asignada para {$detalle->descripcion_producto} debe ser {$detalle->cantidad}."
                        ],
                    ]);
                }
            }

            foreach ($reservas as $item) {
                $detalle = $detalles->get($item['detalle_id']);

                $inv = DB::table('inventario')
                    ->where('id', $item['inventario_id'])
                    ->lockForUpdate()
                    ->first();

                if (
                    !$inv ||
                    (int) $inv->id_producto !== (int) $detalle->producto_id ||
                    (int) $inv->estado !== 1 ||
                    (int) ($inv->sin_inv ?? 0) === 1
                ) {
                    throw ValidationException::withMessages([
                        'inventario' => [
                            'El inventario seleccionado no corresponde al producto o está inactivo.'
                        ],
                    ]);
                }

                $reservado = DB::table('pedido_reservas')
                    ->where('producto_id', $inv->id_producto)
                    ->where('almacen_id', $inv->id_almacen)
                    ->where('local_id', $inv->id_local)
                    ->where('estado', 'activa')
                    ->sum('cantidad');

                $disponible = (int) $inv->stock - (int) $reservado;

                if ((int) $item['cantidad'] > $disponible) {
                    throw ValidationException::withMessages([
                        'inventario' => [
                            "Stock insuficiente para {$detalle->descripcion_producto}. Disponible: {$disponible}."
                        ],
                    ]);
                }

                DB::table('pedido_reservas')->insert([
                    'pedido_id' => $id,
                    'producto_id' => $inv->id_producto,
                    'almacen_id' => $inv->id_almacen,
                    'local_id' => $inv->id_local,
                    'vendedor_id' => $datos['vendedor_id'],
                    'cantidad' => $item['cantidad'],
                    'estado' => 'activa',
                    'generado' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('pedidos')->where('id', $id)->update([
                'vendedor_id' => $datos['vendedor_id'],
                'estado' => 'confirmado',
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pedido confirmado. Las existencias quedaron reservadas sin descontarlas.',
                'data' => $this->cargarPedido($id),
            ]);
        });
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($id, $datos) {
            $pedido = DB::table('pedidos')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado.',
                ], 404);
            }

            if (in_array($pedido->estado, ['entregado', 'cancelado'], true)) {
                throw ValidationException::withMessages([
                    'estado' => ['El pedido no puede cancelarse en su estado actual.'],
                ]);
            }

            DB::table('pedido_reservas')
                ->where('pedido_id', $id)
                ->where('estado', 'activa')
                ->update([
                    'estado' => 'liberada',
                    'updated_at' => now(),
                ]);

            $observaciones = $pedido->observaciones;

            if (!empty($datos['motivo'])) {
                $observaciones = trim(
                    ($observaciones ? $observaciones . "\n" : '') .
                    'Cancelado: ' . $datos['motivo']
                );
            }

            DB::table('pedidos')->where('id', $id)->update([
                'estado' => 'cancelado',
                'observaciones' => $observaciones,
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pedido cancelado; sus reservas activas fueron liberadas.',
                'data' => $this->cargarPedido($id),
            ]);
        });
    }

    public function entregar(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($id) {
            $pedido = DB::table('pedidos')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$pedido) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pedido no encontrado.',
                ], 404);
            }

            if ($pedido->estado !== 'listo') {
                throw ValidationException::withMessages([
                    'estado' => ['Solo se pueden entregar pedidos en estado listo.'],
                ]);
            }

            $reservas = DB::table('pedido_reservas')
                ->where('pedido_id', $id)
                ->where('estado', 'activa')
                ->orderBy('almacen_id')
                ->orderBy('producto_id')
                ->lockForUpdate()
                ->get();

            $detalles = DB::table('detalle_pedidos as d')
                ->join('productos as p', 'p.id', '=', 'd.producto_id')
                ->where('d.pedido_id', $id)
                ->select('d.*', 'p.sin_inv')
                ->get();

            if ($detalles->isEmpty()) {
                throw ValidationException::withMessages([
                    'pedido' => ['El pedido no contiene detalles.'],
                ]);
            }

            // Comprobar que los productos inventariables estén reservados completamente.
            foreach ($detalles as $detalle) {
                if ((int) ($detalle->sin_inv ?? 0) === 1) {
                    continue;
                }

                $cantidadReservada = (int) $reservas
                    ->where('producto_id', $detalle->producto_id)
                    ->sum('cantidad');

                if ($cantidadReservada !== (int) $detalle->cantidad) {
                    throw ValidationException::withMessages([
                        'reservas' => [
                            "La reserva de {$detalle->descripcion_producto} no coincide con la cantidad del pedido."
                        ],
                    ]);
                }
            }

            // Un pedido compuesto exclusivamente por productos sin inventario
            // puede entregarse sin generar movimientos de kardex.
            if ($reservas->isEmpty()) {
                $tieneInventariables = $detalles->contains(
                    fn ($detalle) => (int) ($detalle->sin_inv ?? 0) !== 1
                );

                if ($tieneInventariables) {
                    throw ValidationException::withMessages([
                        'reservas' => ['El pedido contiene productos inventariables sin reservas activas.'],
                    ]);
                }
            }

            // Validar stock por registro de inventario antes de modificarlo.
            $agrupadas = $reservas->groupBy(
                fn ($reserva) => $reserva->almacen_id . '-' .
                    $reserva->local_id . '-' . $reserva->producto_id
            );

            $movimientos = collect();

            foreach ($agrupadas as $grupo) {
                $primera = $grupo->first();
                $cantidadTotal = (int) $grupo->sum('cantidad');

                $inv = DB::table('inventario')
                    ->where('id_producto', $primera->producto_id)
                    ->where('id_almacen', $primera->almacen_id)
                    ->where('id_local', $primera->local_id)
                    ->where('estado', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$inv || (int) ($inv->sin_inv ?? 0) === 1) {
                    throw ValidationException::withMessages([
                        'inventario' => ['No existe un inventario activo válido para completar la entrega.'],
                    ]);
                }

                // Las reservas de otros pedidos deben seguir protegidas.
                $reservadoOtros = DB::table('pedido_reservas')
                    ->where('producto_id', $primera->producto_id)
                    ->where('almacen_id', $primera->almacen_id)
                    ->where('local_id', $primera->local_id)
                    ->where('estado', 'activa')
                    ->where('pedido_id', '!=', $id)
                    ->sum('cantidad');

                $disponibleParaEstePedido =
                    (int) $inv->stock - (int) $reservadoOtros;

                if ($cantidadTotal > $disponibleParaEstePedido) {
                    throw ValidationException::withMessages([
                        'inventario' => [
                            "Stock insuficiente para completar la entrega del producto {$primera->producto_id} en el almacén {$primera->almacen_id}."
                        ],
                    ]);
                }

                $stockNuevo = (int) $inv->stock - $cantidadTotal;

                $producto = DB::table('productos')
                    ->where('id', $primera->producto_id)
                    ->first();

                if (!$producto) {
                    throw ValidationException::withMessages([
                        'productos' => ['No se encontró un producto relacionado con la reserva.'],
                    ]);
                }

                $movimientos->push([
                    'inventario_id' => $inv->id,
                    'almacen_id' => $primera->almacen_id,
                    'local_id' => $primera->local_id,
                    'producto_id' => $primera->producto_id,
                    'codigo' => $producto->codigo,
                    'descripcion' => $producto->descripcion,
                    'cantidad' => $cantidadTotal,
                    'stock_nuevo' => $stockNuevo,
                ]);
            }

            // Agrupar movimientos por almacén.
            $porAlmacen = $movimientos->groupBy('almacen_id');

            foreach ($porAlmacen as $almacenId => $items) {
                $codigoKardex = $this->generarCodigoKardex();

                $nombres = $items
                    ->pluck('descripcion')
                    ->unique()
                    ->implode(', ');

                DB::table('cab_kardex')->insert([
                    'codigo' => $codigoKardex,
                    'id_respon' => auth()->id() ?? 0,
                    'id_almacen' => $almacenId,
                    'nrotrans_ini' => $id,
                    'productos' => $nombres,
                    'fecha' => now()->toDateString(),
                    'tipo_trans' => 'EGRESO',
                    'motivo' => 'ENTREGA PEDIDO',
                    'glosa' => 'Entrega del pedido #' . $id,
                    'estado' => 1,
                ]);

                foreach ($items as $item) {
                    DB::table('inventario')
                        ->where('id', $item['inventario_id'])
                        ->update([
                            'stock' => $item['stock_nuevo'],
                            'fecha' => now(),
                        ]);

                    DB::table('kardex')->insert([
                        'id_kardex' => $codigoKardex,
                        'id_almacen' => $item['almacen_id'],
                        'id_producto' => $item['producto_id'],
                        'cod_producto' => $item['codigo'],
                        'descripcion' => $item['descripcion'],
                        'codigo' => $id,
                        'fecha' => now()->toDateString(),
                        'movto' => 'ENTREGA PEDIDO #' . $id,
                        'ingreso' => 0,
                        'egreso' => $item['cantidad'],
                        'saldo' => $item['stock_nuevo'],
                        'estado' => 1,
                    ]);
                }
            }

            DB::table('pedido_reservas')
                ->where('pedido_id', $id)
                ->where('estado', 'activa')
                ->update([
                    'estado' => 'confirmada',
                    'updated_at' => now(),
                ]);

            DB::table('pedidos')->where('id', $id)->update([
                'estado' => 'entregado',
                'vendido_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pedido entregado. Se descontó el inventario y se generó una cabecera de Kardex por cada almacén utilizado.',
                'data' => $this->cargarPedido($id),
            ]);
        });
    }

    private function generarCodigoKardex(): int
    {
        return (int) DB::table('cab_kardex')
            ->lockForUpdate()
            ->max('codigo') + 1;
    }

    private function cargarPedido(int $id): array
    {
        $pedido = (array) DB::table('pedidos')
            ->where('id', $id)
            ->first();

        if (empty($pedido)) {
            return [];
        }

        $pedido['detalles'] = DB::table('detalle_pedidos as d')
            ->leftJoin('productos as p', 'p.id', '=', 'd.producto_id')
            ->where('d.pedido_id', $id)
            ->select(
                'd.*',
                'p.imagen',
                'p.sin_inv'
            )
            ->get()
            ->all();

        $pedido['reservas'] = DB::table('pedido_reservas as r')
            ->leftJoin('productos as p', 'p.id', '=', 'r.producto_id')
            ->leftJoin('almacenes as a', 'a.id', '=', 'r.almacen_id')
            ->leftJoin('local as l', 'l.id', '=', 'r.local_id')
            ->leftJoin('vendedores as v', 'v.id', '=', 'r.vendedor_id')
            ->where('r.pedido_id', $id)
            ->select(
                'r.*',
                'p.codigo',
                'p.descripcion as producto',
                'a.nombre as almacen',
                'l.nombre as local',
                'v.nombre as vendedor'
            )
            ->get()
            ->all();

        return $pedido;
    }
}
