<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlmacenAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('almacenes')
            ->join('local', 'local.id', '=', 'almacenes.id_local')
            ->select('almacenes.*', 'local.nombre as local_nombre');

        if ($request->filled('q') || $request->filled('buscar')) {
            $texto = trim((string) $request->input('q', $request->input('buscar')));
            $query->where(function ($q) use ($texto) {
                $q->where('almacenes.nombre', 'like', "%{$texto}%")
                  ->orWhere('local.nombre', 'like', "%{$texto}%");
            });
        }

        if ($request->filled('id_local')) {
            $query->where('almacenes.id_local', $request->integer('id_local'));
        }

        if ($request->filled('estado')) {
            $query->where('almacenes.estado', $request->integer('estado'));
        }

        return response()->json([
            'data' => $query->orderBy('almacenes.nombre')->get(),
        ]);
    }

    public function show(int $almacen): JsonResponse
    {
        $data = DB::table('almacenes')
            ->join('local', 'local.id', '=', 'almacenes.id_local')
            ->where('almacenes.id', $almacen)
            ->select('almacenes.*', 'local.nombre as local_nombre')
            ->first();

        if (!$data) {
            return response()->json(['message' => 'Almacén no encontrado.'], 404);
        }

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'id_local' => ['required', 'integer', 'exists:local,id'],
            'estado' => ['nullable', 'integer', 'in:0,1'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $id = DB::table('almacenes')->insertGetId([
            'nombre' => $datos['nombre'],
            'id_local' => $datos['id_local'],
            'estado' => $datos['estado'] ?? (isset($datos['activo']) ? (int) $datos['activo'] : 1),
        ]);

        return response()->json([
            'message' => 'Almacén creado correctamente.',
            'data' => DB::table('almacenes')->where('id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, int $almacen): JsonResponse
    {
        if (!DB::table('almacenes')->where('id', $almacen)->exists()) {
            return response()->json(['message' => 'Almacén no encontrado.'], 404);
        }

        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:50'],
            'id_local' => ['sometimes', 'required', 'integer', 'exists:local,id'],
            'estado' => ['sometimes', 'required', 'integer', 'in:0,1'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        if (isset($datos['activo']) && !isset($datos['estado'])) {
            $datos['estado'] = (int) $datos['activo'];
        }
        unset($datos['activo']);

        if ($datos) {
            DB::table('almacenes')->where('id', $almacen)->update($datos);
        }

        return response()->json([
            'message' => 'Almacén actualizado correctamente.',
            'data' => DB::table('almacenes')->where('id', $almacen)->first(),
        ]);
    }

    public function destroy(int $almacen): JsonResponse
    {
        $registro = DB::table('almacenes')->where('id', $almacen)->first();
        if (!$registro) {
            return response()->json(['message' => 'Almacén no encontrado.'], 404);
        }

        $enUso = DB::table('inventario')->where('id_almacen', $almacen)->exists()
            || DB::table('cab_kardex')->where('id_almacen', $almacen)->exists();

        if ($enUso) {
            return response()->json([
                'message' => 'No se puede desactivar/eliminar el almacén porque tiene movimientos o inventario asociados.',
            ], 409);
        }

        DB::table('almacenes')->where('id', $almacen)->delete();

        return response()->json(['message' => 'Almacén eliminado correctamente.']);
    }
}
