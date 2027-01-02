<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KardexAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_producto' => ['nullable', 'integer', 'min:1'],
            'id_almacen' => ['nullable', 'integer', 'min:1'],
            'movto' => ['nullable', 'string', 'max:50'],
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => [
                'nullable',
                'date',
                'after_or_equal:fecha_desde'
            ],
            'buscar' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DB::table('kardex as k')
            ->leftJoin('productos as p', 'p.id', '=', 'k.id_producto')
            ->leftJoin('almacenes as a', 'a.id', '=', 'k.id_almacen')
            ->select(
                'k.*',
                'p.precio_venta',
                'p.sin_inv',
                'p.estado as producto_estado',
                'a.nombre as almacen_nombre'
            );

        if (!empty($validated['id_producto'])) {
            $query->where(
                'k.id_producto',
                $validated['id_producto']
            );
        }

        if (!empty($validated['id_almacen'])) {
            $query->where(
                'k.id_almacen',
                $validated['id_almacen']
            );
        }

        if (!empty($validated['movto'])) {
            $query->where(
                'k.movto',
                $validated['movto']
            );
        }

        if (!empty($validated['fecha_desde'])) {
            $query->whereDate(
                'k.fecha',
                '>=',
                $validated['fecha_desde']
            );
        }

        if (!empty($validated['fecha_hasta'])) {
            $query->whereDate(
                'k.fecha',
                '<=',
                $validated['fecha_hasta']
            );
        }

        if (!empty($validated['buscar'])) {
            $term = trim($validated['buscar']);

            $query->where(function ($where) use ($term) {
                $where->where('k.cod_producto', 'like', "%{$term}%")
                    ->orWhere('k.descripcion', 'like', "%{$term}%");
            });
        }

        $perPage = $validated['per_page'] ?? 30;

        $data = $query
            ->orderByDesc('k.fecha')
            ->orderByDesc('k.id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $row = DB::table('kardex as k')
            ->leftJoin('productos as p', 'p.id', '=', 'k.id_producto')
            ->leftJoin('almacenes as a', 'a.id', '=', 'k.id_almacen')
            ->where('k.id', $id)
            ->select(
                'k.*',
                'p.precio_venta',
                'p.sin_inv',
                'p.estado as producto_estado',
                'a.nombre as almacen_nombre'
            )
            ->first();

        if (!$row) {
            return response()->json([
                'success' => false,
                'message' => 'Registro Kardex no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $row,
        ]);
    }
}
