<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Marca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarcaAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Marca::with('proveedor');

        if ($request->filled('buscar')) {
            $buscar = trim($request->buscar);

            $query->where('nombre', 'LIKE', "%{$buscar}%");
        }

        if ($request->filled('proveedor_id')) {
            $query->where('proveedor_id', $request->proveedor_id);
        }

        if ($request->filled('activo')) {
            $query->where(
                'activo',
                filter_var($request->activo, FILTER_VALIDATE_BOOLEAN)
            );
        }

        $marcas = $query
            ->orderBy('nombre')
            ->paginate($request->integer('per_page', 100));

        return response()->json([
            'success' => true,
            'data' => $marcas,
        ]);
    }


    public function show(int $id): JsonResponse
    {
        $marca = Marca::with('proveedor')->find($id);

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
                'nullable',
                'boolean',
            ],
        ]);

        $marca = Marca::create([
            'nombre' => $datos['nombre'],
            'proveedor_id' => $datos['proveedor_id'],
            'imagen' => $datos['imagen'] ?? null,
            'activo' => $datos['activo'] ?? true,
        ]);

        $marca->load('proveedor');

        return response()->json([
            'success' => true,
            'message' => 'Marca creada correctamente.',
            'data' => $marca,
        ], 201);
    }


    public function update(Request $request, int $id): JsonResponse
    {
        $marca = Marca::find($id);

        if (!$marca) {
            return response()->json([
                'success' => false,
                'message' => 'Marca no encontrada.',
            ], 404);
        }

        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:100',
                'unique:marcas,nombre,' . $marca->id,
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
                'required',
                'boolean',
            ],
        ]);

        $marca->update($datos);

        $marca->load('proveedor');

        return response()->json([
            'success' => true,
            'message' => 'Marca actualizada correctamente.',
            'data' => $marca,
        ]);
    }


    public function cambiarEstado(int $id): JsonResponse
    {
        $marca = Marca::find($id);

        if (!$marca) {
            return response()->json([
                'success' => false,
                'message' => 'Marca no encontrada.',
            ], 404);
        }

        $marca->activo = !$marca->activo;
        $marca->save();

        return response()->json([
            'success' => true,
            'message' => $marca->activo
                ? 'Marca activada.'
                : 'Marca desactivada.',
            'data' => $marca,
        ]);
    }
}