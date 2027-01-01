<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoriaAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('categorias');

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));

            $query->where('categoria', 'like', "%{$buscar}%");
        }

        $data = $query
            ->orderBy('categoria')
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
        $categoria = DB::table('categorias')
            ->where('id', $id)
            ->first();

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
        $request->merge([
            'categoria' => $request->input(
                'categoria',
                $request->input('nombre')
            ),
        ]);

        $datos = $request->validate([
            'categoria' => [
                'required',
                'string',
                'max:255',
                'unique:categorias,categoria',
            ],
        ]);

        $nombre = trim($datos['categoria']);

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre de la categoría no puede estar vacío.',
            ], 422);
        }

        $id = DB::table('categorias')->insertGetId([
            'categoria' => $nombre,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Categoría creada correctamente.',
            'data' => DB::table('categorias')
                ->where('id', $id)
                ->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $existe = DB::table('categorias')
            ->where('id', $id)
            ->exists();

        if (!$existe) {
            return response()->json([
                'success' => false,
                'message' => 'Categoría no encontrada.',
            ], 404);
        }

        $request->merge([
            'categoria' => $request->input(
                'categoria',
                $request->input('nombre')
            ),
        ]);

        $datos = $request->validate([
            'categoria' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categorias', 'categoria')->ignore($id),
            ],
        ]);

        $nombre = trim($datos['categoria']);

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre de la categoría no puede estar vacío.',
            ], 422);
        }

        DB::table('categorias')
            ->where('id', $id)
            ->update([
                'categoria' => $nombre,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Categoría actualizada correctamente.',
            'data' => DB::table('categorias')
                ->where('id', $id)
                ->first(),
        ]);
    }

    public function cambiarEstado(int $id): JsonResponse
    {
        $categoria = DB::table('categorias')
            ->where('id', $id)
            ->first();

        if (!$categoria) {
            return response()->json([
                'success' => false,
                'message' => 'Categoría no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => false,
            'message' => 'No es posible cambiar el estado. La tabla categorias no dispone de una columna estado.',
        ], 422);
    }
}
