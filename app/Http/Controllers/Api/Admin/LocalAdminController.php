<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocalAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('local');

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));
            $query->where(function ($q) use ($buscar) {
                $q->where('nombre', 'like', "%{$buscar}%")
                  ->orWhere('direccion', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', (int) $request->input('estado'));
        }

        $data = $query->orderBy('nombre')
            ->paginate(min(max($request->integer('per_page', 20), 1), 200));

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function show(int $id): JsonResponse
    {
        $local = DB::table('local')->where('id', $id)->first();
        if (!$local) {
            return response()->json(['success' => false, 'message' => 'Local no encontrado.'], 404);
        }

        $local->almacenes = DB::table('almacenes')->where('id_local', $id)->orderBy('nombre')->get();

        return response()->json(['success' => true, 'data' => $local]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'direccion' => ['required', 'string', 'max:255'],
            'estado' => ['nullable', 'integer', 'in:0,1'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $id = DB::table('local')->insertGetId([
            'nombre' => $datos['nombre'],
            'direccion' => $datos['direccion'],
            'estado' => $datos['estado'] ?? (isset($datos['activo']) ? (int) $datos['activo'] : 1),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Local creado correctamente.',
            'data' => DB::table('local')->where('id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!DB::table('local')->where('id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Local no encontrado.'], 404);
        }

        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'direccion' => ['sometimes', 'required', 'string', 'max:255'],
            'estado' => ['sometimes', 'required', 'integer', 'in:0,1'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        if (isset($datos['activo']) && !isset($datos['estado'])) {
            $datos['estado'] = (int) $datos['activo'];
        }
        unset($datos['activo']);

        if ($datos) {
            DB::table('local')->where('id', $id)->update($datos);
        }

        return response()->json([
            'success' => true,
            'message' => 'Local actualizado correctamente.',
            'data' => DB::table('local')->where('id', $id)->first(),
        ]);
    }

    public function cambiarEstado(int $id): JsonResponse
    {
        $local = DB::table('local')->where('id', $id)->first();
        if (!$local) {
            return response()->json(['success' => false, 'message' => 'Local no encontrado.'], 404);
        }

        DB::table('local')->where('id', $id)->update(['estado' => $local->estado ? 0 : 1]);

        return response()->json([
            'success' => true,
            'message' => 'Estado del local actualizado.',
            'data' => DB::table('local')->where('id', $id)->first(),
        ]);
    }
}
