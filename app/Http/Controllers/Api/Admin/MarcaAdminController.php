<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MarcaAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('marcas')
            ->leftJoin(
                'proveedores',
                'proveedores.id',
                '=',
                'marcas.proveedor_id'
            )
            ->select(
                'marcas.*',
                'proveedores.nombre as proveedor_nombre'
            );

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));

            $query->where(function ($q) use ($buscar) {
                $q->where('marcas.nombre', 'like', "%{$buscar}%")
                    ->orWhere('proveedores.nombre', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('proveedor_id')) {
            $query->where(
                'marcas.proveedor_id',
                $request->integer('proveedor_id')
            );
        }

        if ($request->has('activo') && $request->input('activo') !== '') {
            $query->where(
                'marcas.activo',
                $request->boolean('activo')
            );
        }

        $data = $query
            ->orderBy('marcas.nombre')
            ->paginate(
                min(max($request->integer('per_page', 100), 1), 200)
            );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $marca = DB::table('marcas')
            ->leftJoin(
                'proveedores',
                'proveedores.id',
                '=',
                'marcas.proveedor_id'
            )
            ->select(
                'marcas.*',
                'proveedores.nombre as proveedor_nombre'
            )
            ->where('marcas.id', $id)
            ->first();

        if (!$marca) {
            return response()->json([
                'success' => false,
                'message' => 'Marca no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $marca,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'nombre' => trim((string) $request->input('nombre', '')),
        ]);

        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:100',
                'unique:marcas,nombre',
            ],
            'proveedor_id' => [
                'required',
                'integer',
                'exists:proveedores,id',
            ],
            'imagen' => [
                'nullable',
                'string',
                'max:255',
            ],
            'activo' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $id = DB::table('marcas')->insertGetId([
            'nombre' => $datos['nombre'],
            'proveedor_id' => $datos['proveedor_id'],
            'imagen' => $datos['imagen'] ?? null,
            'activo' => $datos['activo'] ?? true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $marca = DB::table('marcas')
            ->leftJoin(
                'proveedores',
                'proveedores.id',
                '=',
                'marcas.proveedor_id'
            )
            ->select(
                'marcas.*',
                'proveedores.nombre as proveedor_nombre'
            )
            ->where('marcas.id', $id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Marca creada correctamente.',
            'data' => $marca,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $existe = DB::table('marcas')
            ->where('id', $id)
            ->exists();

        if (!$existe) {
            return response()->json([
                'success' => false,
                'message' => 'Marca no encontrada.',
            ], 404);
        }

        if ($request->has('nombre')) {
            $request->merge([
                'nombre' => trim((string) $request->input('nombre')),
            ]);
        }

        $datos = $request->validate([
            'nombre' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('marcas', 'nombre')->ignore($id),
            ],
            'proveedor_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:proveedores,id',
            ],
            'imagen' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'activo' => [
                'sometimes',
                'boolean',
            ],
        ]);

        if (empty($datos)) {
            return response()->json([
                'success' => false,
                'message' => 'No se recibieron datos para actualizar.',
            ], 422);
        }

        $datos['updated_at'] = now();

        DB::table('marcas')
            ->where('id', $id)
            ->update($datos);

        $marca = DB::table('marcas')
            ->leftJoin(
                'proveedores',
                'proveedores.id',
                '=',
                'marcas.proveedor_id'
            )
            ->select(
                'marcas.*',
                'proveedores.nombre as proveedor_nombre'
            )
            ->where('marcas.id', $id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Marca actualizada correctamente.',
            'data' => $marca,
        ]);
    }

    public function cambiarEstado(int $id): JsonResponse
    {
        $marca = DB::table('marcas')
            ->where('id', $id)
            ->first();

        if (!$marca) {
            return response()->json([
                'success' => false,
                'message' => 'Marca no encontrada.',
            ], 404);
        }

        $nuevoEstado = !$marca->activo;

        DB::table('marcas')
            ->where('id', $id)
            ->update([
                'activo' => $nuevoEstado,
                'updated_at' => now(),
            ]);

        $actualizada = DB::table('marcas')
            ->leftJoin(
                'proveedores',
                'proveedores.id',
                '=',
                'marcas.proveedor_id'
            )
            ->select(
                'marcas.*',
                'proveedores.nombre as proveedor_nombre'
            )
            ->where('marcas.id', $id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => $nuevoEstado
                ? 'Marca activada correctamente.'
                : 'Marca desactivada correctamente.',
            'data' => $actualizada,
        ]);
    }
}
