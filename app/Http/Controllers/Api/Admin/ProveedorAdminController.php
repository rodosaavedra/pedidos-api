<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProveedorAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('proveedores');

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));

            $query->where(function ($q) use ($buscar) {
                $q->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('telefono', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('documento', 'like', "%{$buscar}%");
            });
        }

        $data = $query
            ->orderBy('nombre')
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
        $proveedor = DB::table('proveedores')
            ->where('id', $id)
            ->first();

        if (!$proveedor) {
            return response()->json([
                'success' => false,
                'message' => 'Proveedor no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $proveedor,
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
            ],
            'documento' => [
                'nullable',
                'integer',
            ],
            'email' => [
                'nullable',
                'email',
            ],
            'telefono' => [
                'nullable',
                'string',
            ],
            'direccion' => [
                'nullable',
                'string',
            ],
            'fecha_nacimiento' => [
                'nullable',
                'date',
            ],
            'limite_deuda' => [
                'required',
                'numeric',
                'min:0',
            ],
        ]);

        if ($datos['nombre'] === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre del proveedor es obligatorio.',
            ], 422);
        }

        $id = DB::table('proveedores')->insertGetId([
            'nombre' => $datos['nombre'],
            'documento' => $datos['documento'] ?? null,
            'email' => $datos['email'] ?? null,
            'telefono' => $datos['telefono'] ?? null,
            'direccion' => $datos['direccion'] ?? null,
            'fecha_nacimiento' => $datos['fecha_nacimiento'] ?? null,
            'limite_deuda' => $datos['limite_deuda'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Proveedor creado correctamente.',
            'data' => DB::table('proveedores')
                ->where('id', $id)
                ->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $existe = DB::table('proveedores')
            ->where('id', $id)
            ->exists();

        if (!$existe) {
            return response()->json([
                'success' => false,
                'message' => 'Proveedor no encontrado.',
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
            ],
            'documento' => [
                'sometimes',
                'nullable',
                'integer',
            ],
            'email' => [
                'sometimes',
                'nullable',
                'email',
            ],
            'telefono' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'direccion' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'fecha_nacimiento' => [
                'sometimes',
                'nullable',
                'date',
            ],
            'limite_deuda' => [
                'sometimes',
                'required',
                'numeric',
                'min:0',
            ],
        ]);

        if (array_key_exists('nombre', $datos) && $datos['nombre'] === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre del proveedor no puede estar vacío.',
            ], 422);
        }

        if (empty($datos)) {
            return response()->json([
                'success' => false,
                'message' => 'No se recibieron datos para actualizar.',
            ], 422);
        }

        DB::table('proveedores')
            ->where('id', $id)
            ->update($datos);

        return response()->json([
            'success' => true,
            'message' => 'Proveedor actualizado correctamente.',
            'data' => DB::table('proveedores')
                ->where('id', $id)
                ->first(),
        ]);
    }

    public function cambiarEstado(int $id): JsonResponse
    {
        $existe = DB::table('proveedores')
            ->where('id', $id)
            ->exists();

        if (!$existe) {
            return response()->json([
                'success' => false,
                'message' => 'Proveedor no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => false,
            'message' => 'No se puede cambiar el estado porque la tabla proveedores no dispone de una columna estado o activo.',
        ], 422);
    }
}
