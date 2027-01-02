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
            ->leftJoin('local', 'local.id', '=', 'almacenes.id_local')
            ->select(
                'almacenes.*',
                'local.nombre as local_nombre'
            );

        if ($request->filled('q') || $request->filled('buscar')) {
            $texto = trim((string) $request->input(
                'q',
                $request->input('buscar')
            ));

            $query->where(function ($q) use ($texto) {
                $q->where('almacenes.nombre', 'like', "%{$texto}%")
                    ->orWhere('local.nombre', 'like', "%{$texto}%");
            });
        }

        if ($request->filled('id_local')) {
            $query->where(
                'almacenes.id_local',
                $request->integer('id_local')
            );
        }

        if ($request->has('estado') && $request->input('estado') !== '') {
            $query->where(
                'almacenes.estado',
                $request->integer('estado')
            );
        }

        $data = $query
            ->orderBy('almacenes.nombre')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function show(int $almacen): JsonResponse
    {
        $data = DB::table('almacenes')
            ->leftJoin('local', 'local.id', '=', 'almacenes.id_local')
            ->select(
                'almacenes.*',
                'local.nombre as local_nombre'
            )
            ->where('almacenes.id', $almacen)
            ->first();

        if (!$data) {
            return response()->json([
                'success' => false,
                'message' => 'Almacén no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->has('estado') && $request->has('activo')) {
            $request->merge([
                'estado' => (int) $request->boolean('activo'),
            ]);
        }

        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:50',
            ],
            'id_local' => [
                'required',
                'integer',
                'exists:local,id',
            ],
            'estado' => [
                'sometimes',
                'nullable',
                'integer',
                'in:0,1',
            ],
            'activo' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $nombre = trim($datos['nombre']);

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre del almacén es obligatorio.',
            ], 422);
        }

        $id = DB::table('almacenes')->insertGetId([
            'nombre' => $nombre,
            'id_local' => $datos['id_local'],
            'estado' => $datos['estado'] ?? 1,
        ]);

        $almacen = DB::table('almacenes')
            ->leftJoin('local', 'local.id', '=', 'almacenes.id_local')
            ->select(
                'almacenes.*',
                'local.nombre as local_nombre'
            )
            ->where('almacenes.id', $id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Almacén creado correctamente.',
            'data' => $almacen,
        ], 201);
    }

    public function update(Request $request, int $almacen): JsonResponse
    {
        $existe = DB::table('almacenes')
            ->where('id', $almacen)
            ->exists();

        if (!$existe) {
            return response()->json([
                'success' => false,
                'message' => 'Almacén no encontrado.',
            ], 404);
        }

        if (!$request->has('estado') && $request->has('activo')) {
            $request->merge([
                'estado' => (int) $request->boolean('activo'),
            ]);
        }

        $datos = $request->validate([
            'nombre' => [
                'sometimes',
                'required',
                'string',
                'max:50',
            ],
            'id_local' => [
                'sometimes',
                'required',
                'integer',
                'exists:local,id',
            ],
            'estado' => [
                'sometimes',
                'required',
                'integer',
                'in:0,1',
            ],
            'activo' => [
                'sometimes',
                'boolean',
            ],
        ]);

        if (isset($datos['nombre'])) {
            $datos['nombre'] = trim($datos['nombre']);

            if ($datos['nombre'] === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'El nombre del almacén no puede estar vacío.',
                ], 422);
            }
        }

        unset($datos['activo']);

        if (empty($datos)) {
            return response()->json([
                'success' => false,
                'message' => 'No se recibieron datos para actualizar.',
            ], 422);
        }

        DB::table('almacenes')
            ->where('id', $almacen)
            ->update($datos);

        $actualizado = DB::table('almacenes')
            ->leftJoin('local', 'local.id', '=', 'almacenes.id_local')
            ->select(
                'almacenes.*',
                'local.nombre as local_nombre'
            )
            ->where('almacenes.id', $almacen)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Almacén actualizado correctamente.',
            'data' => $actualizado,
        ]);
    }

    public function destroy(int $almacen): JsonResponse
    {
        $registro = DB::table('almacenes')
            ->where('id', $almacen)
            ->first();

        if (!$registro) {
            return response()->json([
                'success' => false,
                'message' => 'Almacén no encontrado.',
            ], 404);
        }

        if ((int) $registro->estado === 0) {
            return response()->json([
                'success' => true,
                'message' => 'El almacén ya se encuentra desactivado.',
                'data' => $registro,
            ]);
        }

        DB::table('almacenes')
            ->where('id', $almacen)
            ->update([
                'estado' => 0,
            ]);

        $actualizado = DB::table('almacenes')
            ->where('id', $almacen)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Almacén desactivado correctamente. Se conservaron sus registros históricos.',
            'data' => $actualizado,
        ]);
    }
}
