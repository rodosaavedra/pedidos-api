<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CategoriaAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Categoria::query();

        if ($request->filled('buscar')) {
            $buscar = trim($request->buscar);

            $query->where(function ($q) use ($buscar) {
                $q->where('nombre', 'LIKE', "%{$buscar}%")
                  ->orWhere('descripcion', 'LIKE', "%{$buscar}%");
            });
        }

        if ($request->filled('activo')) {
            $query->where(
                'activo',
                filter_var($request->activo, FILTER_VALIDATE_BOOLEAN)
            );
        }

        $categorias = $query
            ->orderBy('nombre')
            ->paginate($request->integer('per_page', 100));

        return response()->json([
            'success' => true,
            'data' => $categorias,
        ]);
    }


    public function show(int $id): JsonResponse
    {
        $categoria = Categoria::find($id);

        if (!$categoria) {
            return response()->json([
                'success' => false,
                'message' => 'Categoría no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $categoria,
        ]);
    }


    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:100',
                'unique:categorias,nombre',
            ],

            'descripcion' => [
                'nullable',
                'string',
                'max:255',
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

        // Si no envían descripción, usamos el mismo valor de nombre
        $datos['descripcion'] = $datos['descripcion'] ?? $datos['nombre'];

        $categoria = Categoria::create([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'imagen' => $datos['imagen'] ?? null,
            'activo' => $datos['activo'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Categoría creada correctamente.',
            'data' => $categoria,
        ], 201);
    }


    public function update(Request $request, int $id): JsonResponse
    {
        $categoria = Categoria::find($id);

        if (!$categoria) {
            return response()->json([
                'success' => false,
                'message' => 'Categoría no encontrada.',
            ], 404);
        }

        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:100',
                'unique:categorias,nombre,' . $categoria->id,
            ],

            'descripcion' => [
                'nullable',
                'string',
                'max:255',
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

        // Si no envían descripción, usamos el mismo valor de nombre
        $datos['descripcion'] = $datos['descripcion'] ?? $datos['nombre'];

        $categoria->update($datos);

        return response()->json([
            'success' => true,
            'message' => 'Categoría actualizada correctamente.',
            'data' => $categoria,
        ]);
    }


    public function cambiarEstado(int $id): JsonResponse
    {
        $categoria = Categoria::find($id);

        if (!$categoria) {
            return response()->json([
                'success' => false,
                'message' => 'Categoría no encontrada.',
            ], 404);
        }

        $categoria->activo = !$categoria->activo;
        $categoria->save();

        return response()->json([
            'success' => true,
            'message' => $categoria->activo
                ? 'Categoría activada.'
                : 'Categoría desactivada.',
            'data' => $categoria,
        ]);
    }
}