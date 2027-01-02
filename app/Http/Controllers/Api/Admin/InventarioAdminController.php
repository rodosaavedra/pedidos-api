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
            ->where(function ($w) {
                $w->whereNull('p.sin_inv')
                  ->orWhere('p.sin_inv', '!=', 1);
            })
            ->select(
                'i.*',
                'p.codigo as producto_codigo',
                'p.descripcion as producto_descripcion',
                'p.precio_venta',
                'p.sin_inv as producto_sin_inv',
                'a.nombre as almacen_nombre',
                'l.nombre as local_nombre'
            );

        foreach (['id_producto', 'id_almacen', 'id_local'] as $field) {
            if ($request->filled($field)) {
                $q->where('i.' . $field, $request->integer($field));
            }
        }

        if ($request->filled('buscar')) {
            $term = trim($request->input('buscar'));

            $q->where(function ($w) use ($term) {
                $w->where('p.codigo', 'like', "%{$term}%")
                  ->orWhere('p.descripcion', 'like', "%{$term}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return response()->json([
            'success' => true,
            'data' => $q->orderByDesc('i.id')->paginate($perPage),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $row = DB::table('inventario as i')
            ->join('productos as p', 'p.id', '=', 'i.id_producto')
            ->leftJoin('almacenes as a', 'a.id', '=', 'i.id_almacen')
            ->leftJoin('local as l', 'l.id', '=', 'i.id_local')
            ->where('i.id', $id)
            ->where(function ($w) {
                $w->whereNull('p.sin_inv')
                  ->orWhere('p.sin_inv', '!=', 1);
            })
            ->select(
                'i.*',
                'p.codigo as producto_codigo',
                'p.descripcion as producto_descripcion',
                'p.sin_inv as producto_sin_inv',
                'a.nombre as almacen_nombre',
                'l.nombre as local_nombre'
            )
            ->first();

        if (!$row) {
            return response()->json([
                'success' => false,
                'message' => 'Inventario no encontrado.',
            ], 404);
        }

        $row->reservado = $this->cantidadReservada(
            $row->id_producto,
            $row->id_almacen,
            $row->id_local
        );

        $row->disponible = (int) $row->stock - $row->reservado;

        return response()->json([
            'success' => true,
            'data' => $row,
        ]);
    }

    public function buscarProductos(Request $request): JsonResponse
    {
        $term = trim($request->input('buscar', ''));

        if ($term === '') {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $rows = DB::table('productos')
            ->where('estado', 1)
            ->where(function ($w) {
                $w->whereNull('sin_inv')
                  ->orWhere('sin_inv', '!=', 1);
            })
            ->where(function ($q) use ($term) {
                $q->where('codigo', 'like', "%{$term}%")
                  ->orWhere('descripcion', 'like', "%{$term}%");
            })
            ->orderBy('descripcion')
            ->limit(30)
            ->get([
                'id',
                'codigo',
                'descripcion',
                'precio_venta',
                'sin_inv',
                'estado',
            ]);

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function buscar(Request $request): JsonResponse
    {
        $term = trim($request->input('buscar', ''));

        if ($term === '') {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $q = DB::table('inventario as i')
            ->join('productos as p', 'p.id', '=', 'i.id_producto')
            ->where('p.estado', 1)
            ->where(function ($w) {
                $w->whereNull('p.sin_inv')
                  ->orWhere('p.sin_inv', '!=', 1);
            })
            ->where(function ($w) use ($term) {
                $w->where('p.codigo', 'like', "%{$term}%")
                  ->orWhere('p.descripcion', 'like', "%{$term}%");
            });

        foreach (['id_almacen', 'id_local'] as $field) {
            if ($request->filled($field)) {
                $q->where('i.' . $field, $request->integer($field));
            }
        }

        $rows = $q->select(
                'i.*',
                'p.codigo as producto_codigo',
                'p.descripcion as producto_descripcion',
                'p.precio_venta',
                'p.sin_inv as producto_sin_inv'
            )
            ->orderBy('p.descripcion')
            ->limit(50)
            ->get();

        foreach ($rows as $row) {
            $row->reservado = $this->cantidadReservada(
                $row->id_producto,
                $row->id_almacen,
                $row->id_local
            );

            $row->disponible = (int) $row->stock - $row->reservado;
        }

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function ingreso(Request $request): JsonResponse
    {
        return $this->registrarMovimiento($request, 'INGRESO');
    }

    public function egreso(Request $request): JsonResponse
    {
        return $this->registrarMovimiento($request, 'EGRESO');
    }

    private function registrarMovimiento(
        Request $request,
        string $tipo
    ): JsonResponse {
        $data = $request->validate([
            'id_almacen' => [
                'required',
                'integer',
                'exists:almacenes,id',
            ],
            'id_local' => [
                'required',
                'integer',
                'exists:local,id',
            ],
            'fecha' => ['nullable', 'date'],
            'observacion' => ['nullable', 'string', 'max:1000'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.id_producto' => [
                'required',
                'integer',
                'exists:productos,id',
            ],
            'detalles.*.cantidad' => [
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $userId = auth()->id();

        if (!$userId) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no autenticado.',
            ], 401);
        }

        $almacen = DB::table('almacenes')
            ->where('id', $data['id_almacen'])
            ->where('id_local', $data['id_local'])
            ->where('estado', 1)
            ->first();

        if (!$almacen) {
            throw ValidationException::withMessages([
                'id_almacen' => [
                    'El almacén no pertenece al local seleccionado o está inactivo.',
                ],
            ]);
        }

        $result = DB::transaction(function () use ($data, $tipo, $userId) {
            $codigo = $this->generarCodigoKardex();

            $cabId = DB::table('cab_kardex')->insertGetId([
                'codigo' => $codigo,
                'id_respon' => $userId,
                'id_almacen' => $data['id_almacen'],
                'nrotrans_ini' => null,
                'productos' => count($data['detalles']),
                'fecha' => $data['fecha'] ?? now()->toDateString(),
                'tipo_trans' => $tipo,
                'motivo' => $tipo,
                'glosa' => $data['observacion'] ?? null,
                'estado' => 1,
            ]);

            foreach ($data['detalles'] as $detalle) {
                $producto = DB::table('productos')
                    ->where('id', $detalle['id_producto'])
                    ->lockForUpdate()
                    ->first();

                if (!$producto || (int) $producto->estado !== 1) {
                    throw ValidationException::withMessages([
                        'detalles' => [
                            'Uno de los productos no existe o está inactivo.',
                        ],
                    ]);
                }

                if ((int) $producto->sin_inv === 1) {
                    throw ValidationException::withMessages([
                        'detalles' => [
                            "El producto {$producto->codigo} está definido como sin inventario y no puede generar movimientos de Kardex.",
                        ],
                    ]);
                }

                $inventario = DB::table('inventario')
                    ->where('id_producto', $producto->id)
                    ->where('id_almacen', $data['id_almacen'])
                    ->where('id_local', $data['id_local'])
                    ->lockForUpdate()
                    ->first();

                if (!$inventario) {
                    if ($tipo === 'EGRESO') {
                        throw ValidationException::withMessages([
                            'detalles' => [
                                "No existe inventario para {$producto->codigo} en el almacén seleccionado.",
                            ],
                        ]);
                    }

                    $inventarioId = DB::table('inventario')->insertGetId([
                        'id_local' => $data['id_local'],
                        'id_almacen' => $data['id_almacen'],
                        'id_producto' => $producto->id,
                        'cod_producto' => $producto->codigo,
                        'descripcion' => $producto->descripcion,
                        'stock' => 0,
                        'estado' => 1,
                        'ventas' => 0,
                        'compras' => 0,
                        'fecha' => now(),
                        'sin_inv' => $producto->sin_inv,
                    ]);

                    $inventario = DB::table('inventario')
                        ->where('id', $inventarioId)
                        ->lockForUpdate()
                        ->first();
                }

                if ((int) $inventario->estado !== 1) {
                    throw ValidationException::withMessages([
                        'detalles' => [
                            "El inventario del producto {$producto->codigo} está inactivo.",
                        ],
                    ]);
                }

                if ((int) $inventario->sin_inv === 1) {
                    throw ValidationException::withMessages([
                        'detalles' => [
                            "El inventario del producto {$producto->codigo} está marcado como sin inventario.",
                        ],
                    ]);
                }

                $cantidad = (int) $detalle['cantidad'];
                $stockActual = (int) $inventario->stock;

                $reservado = $this->cantidadReservada(
                    $producto->id,
                    $data['id_almacen'],
                    $data['id_local']
                );

                if ($tipo === 'EGRESO') {
                    $disponible = $stockActual - $reservado;

                    if ($cantidad > $disponible) {
                        throw ValidationException::withMessages([
                            'detalles' => [
                                "Stock disponible insuficiente para {$producto->codigo}. Disponible: {$disponible}.",
                            ],
                        ]);
                    }

                    $nuevoStock = $stockActual - $cantidad;
                } else {
                    $nuevoStock = $stockActual + $cantidad;
                }

                DB::table('inventario')
                    ->where('id', $inventario->id)
                    ->update([
                        'stock' => $nuevoStock,
                    ]);

                DB::table('kardex')->insert([
                    'id_kardex' => $codigo,
                    'id_almacen' => $data['id_almacen'],
                    'id_producto' => $producto->id,
                    'cod_producto' => $producto->codigo,
                    'descripcion' => $producto->descripcion,
                    'codigo' => $codigo,
                    'fecha' => $data['fecha'] ?? now()->toDateString(),
                    'movto' => $tipo,
                    'ingreso' => $tipo === 'INGRESO' ? $cantidad : 0,
                    'egreso' => $tipo === 'EGRESO' ? $cantidad : 0,
                    'saldo' => $nuevoStock,
                    'estado' => 1,
                ]);
            }

            return DB::table('cab_kardex')
                ->where('id', $cabId)
                ->first();
        });

        return response()->json([
            'success' => true,
            'message' => strtolower($tipo) . ' registrado correctamente.',
            'data' => $result,
        ], 201);
    }

    public function kardex(int $id): JsonResponse
    {
        $cabecera = DB::table('cab_kardex')
            ->where('id', $id)
            ->first();

        if (!$cabecera) {
            return response()->json([
                'success' => false,
                'message' => 'Movimiento Kardex no encontrado.',
            ], 404);
        }

        $cabecera->detalles = DB::table('kardex')
            ->where('id_kardex', $cabecera->codigo)
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $cabecera,
        ]);
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'motivo_anulacion' => [
                'required',
                'string',
                'max:255',
            ],
        ]);

        $userId = auth()->id();

        if (!$userId) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no autenticado.',
            ], 401);
        }

        $resultado = DB::transaction(function () use ($id, $data, $userId) {
            $original = DB::table('cab_kardex')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$original) {
                throw ValidationException::withMessages([
                    'id' => ['No se encontró el movimiento que desea anular.'],
                ]);
            }

            if ((int) $original->estado !== 1) {
                throw ValidationException::withMessages([
                    'id' => ['Este movimiento ya fue anulado o está inactivo.'],
                ]);
            }

            $tipoOriginal = strtoupper(trim((string) $original->tipo_trans));

            if (!in_array($tipoOriginal, ['INGRESO', 'EGRESO'], true)) {
                throw ValidationException::withMessages([
                    'id' => [
                        'Solo se pueden anular ingresos y egresos manuales desde esta operación.',
                    ],
                ]);
            }

            $detalles = DB::table('kardex')
                ->where('id_kardex', $original->codigo)
                ->lockForUpdate()
                ->get();

            if ($detalles->isEmpty()) {
                throw ValidationException::withMessages([
                    'id' => ['El movimiento no tiene detalles de Kardex para compensar.'],
                ]);
            }

            $almacen = DB::table('almacenes')
                ->where('id', $original->id_almacen)
                ->first();

            if (!$almacen) {
                throw ValidationException::withMessages([
                    'id' => ['No se encontró el almacén del movimiento original.'],
                ]);
            }

            $tipoCompensatorio = $tipoOriginal === 'INGRESO'
                ? 'EGRESO'
                : 'INGRESO';

            $codigoNuevo = $this->generarCodigoKardex();

            $cabCompensatoriaId = DB::table('cab_kardex')->insertGetId([
                'codigo' => $codigoNuevo,
                'id_respon' => $userId,
                'id_almacen' => $original->id_almacen,
                'nrotrans_ini' => $original->codigo,
                'productos' => $detalles->count(),
                'fecha' => now()->toDateString(),
                'tipo_trans' => 'ANULACION ' . $tipoOriginal,
                'motivo' => 'ANULACION',
                'glosa' => $data['motivo_anulacion'],
                'estado' => 1,
            ]);

            foreach ($detalles as $detalle) {
                $inventario = DB::table('inventario')
                    ->where('id_producto', $detalle->id_producto)
                    ->where('id_almacen', $original->id_almacen)
                    ->where('id_local', $almacen->id_local)
                    ->lockForUpdate()
                    ->first();

                if (!$inventario) {
                    throw ValidationException::withMessages([
                        'id' => [
                            "No existe inventario para el producto {$detalle->cod_producto}.",
                        ],
                    ]);
                }

                $cantidadIngreso = (int) $detalle->ingreso;
                $cantidadEgreso = (int) $detalle->egreso;

                if ($tipoOriginal === 'INGRESO') {
                    $cantidad = $cantidadIngreso;

                    if ($cantidad <= 0) {
                        throw ValidationException::withMessages([
                            'id' => [
                                "El detalle de {$detalle->cod_producto} no tiene una cantidad válida para compensar.",
                            ],
                        ]);
                    }

                    $reservado = $this->cantidadReservada(
                        $detalle->id_producto,
                        $original->id_almacen,
                        $almacen->id_local
                    );

                    $disponible = (int) $inventario->stock - $reservado;

                    if ($cantidad > $disponible) {
                        throw ValidationException::withMessages([
                            'id' => [
                                "No se puede anular el ingreso de {$detalle->cod_producto}. El stock disponible es insuficiente por las reservas actuales.",
                            ],
                        ]);
                    }

                    $nuevoStock = (int) $inventario->stock - $cantidad;
                } else {
                    $cantidad = $cantidadEgreso;

                    if ($cantidad <= 0) {
                        throw ValidationException::withMessages([
                            'id' => [
                                "El detalle de {$detalle->cod_producto} no tiene una cantidad válida para compensar.",
                            ],
                        ]);
                    }

                    $nuevoStock = (int) $inventario->stock + $cantidad;
                }

                DB::table('inventario')
                    ->where('id', $inventario->id)
                    ->update([
                        'stock' => $nuevoStock,
                    ]);

                DB::table('kardex')->insert([
                    'id_kardex' => $codigoNuevo,
                    'id_almacen' => $original->id_almacen,
                    'id_producto' => $detalle->id_producto,
                    'cod_producto' => $detalle->cod_producto,
                    'descripcion' => $detalle->descripcion,
                    'codigo' => $codigoNuevo,
                    'fecha' => now()->toDateString(),
                    'movto' => 'ANULACION ' . $tipoOriginal,
                    'ingreso' => $tipoCompensatorio === 'INGRESO' ? $cantidad : 0,
                    'egreso' => $tipoCompensatorio === 'EGRESO' ? $cantidad : 0,
                    'saldo' => $nuevoStock,
                    'estado' => 1,
                ]);
            }

            DB::table('cab_kardex')
                ->where('id', $original->id)
                ->update([
                    'estado' => 0,
                ]);

            return DB::table('cab_kardex')
                ->where('id', $cabCompensatoriaId)
                ->first();
        });

        return response()->json([
            'success' => true,
            'message' => 'Movimiento anulado mediante un movimiento compensatorio.',
            'data' => $resultado,
        ]);
    }

    private function cantidadReservada(
        int $productoId,
        int $almacenId,
        int $localId
    ): int {
        return (int) DB::table('pedido_reservas')
            ->where('producto_id', $productoId)
            ->where('almacen_id', $almacenId)
            ->where('local_id', $localId)
            ->whereIn('estado', ['activa', 'confirmada'])
            ->sum('cantidad');
    }

    private function generarCodigoKardex(): int
    {
        return ((int) DB::table('cab_kardex')
            ->lockForUpdate()
            ->max('codigo')) + 1;
    }
}
