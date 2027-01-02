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
            ->paginate(
                min(max($request->integer('per_page', 20), 1), 200)
            );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $local = DB::table('local')->where('id', $id)->first();

        if (!$local) {
            return response()->json([
                'success' => false,
                'message' => 'Local no encontrado.',
            ], 404);
        }

        $local->almacenes = DB::table('almacenes')
            ->where('id_local', $id)
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $local,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string'],
            'direccion' => ['required', 'string'],
            'estado' => ['nullable', 'integer', 'in:0,1'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $nombre = trim($datos['nombre']);
        $direccion = trim($datos['direccion']);

        if ($nombre === '' || $direccion === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre y la dirección son obligatorios.',
            ], 422);
        }

        $estado = $datos['estado']
            ?? (isset($datos['activo']) ? (int) $datos['activo'] : 1);

        $id = DB::table('local')->insertGetId([
            'nombre' => $nombre,
            'direccion' => $direccion,
            'estado' => $estado,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Local creado correctamente.',
            'data' => DB::table('local')->where('id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $local = DB::table('local')->where('id', $id)->first();

        if (!$local) {
            return response()->json([
                'success' => false,
                'message' => 'Local no encontrado.',
            ], 404);
        }

        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string'],
            'direccion' => ['sometimes', 'required', 'string'],
            'estado' => ['sometimes', 'required', 'integer', 'in:0,1'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        if (isset($datos['nombre'])) {
            $datos['nombre'] = trim($datos['nombre']);

            if ($datos['nombre'] === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'El nombre no puede estar vacío.',
                ], 422);
            }
        }

        if (isset($datos['direccion'])) {
            $datos['direccion'] = trim($datos['direccion']);

            if ($datos['direccion'] === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'La dirección no puede estar vacía.',
                ], 422);
            }
        }

        if (isset($datos['activo']) && !array_key_exists('estado', $datos)) {
            $datos['estado'] = (int) $datos['activo'];
        }

        unset($datos['activo']);

        if (isset($datos['estado']) && (int) $datos['estado'] === 0) {
            $bloqueo = $this->verificarAlmacenesActivos($id);

            if ($bloqueo) {
                return $bloqueo;
            }
        }

        if (!empty($datos)) {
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
            return response()->json([
                'success' => false,
                'message' => 'Local no encontrado.',
            ], 404);
        }

        $nuevoEstado = $local->estado ? 0 : 1;

        if ($nuevoEstado === 0) {
            $bloqueo = $this->verificarAlmacenesActivos($id);

            if ($bloqueo) {
                return $bloqueo;
            }
        }

        DB::table('local')->where('id', $id)->update([
            'estado' => $nuevoEstado,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Estado del local actualizado correctamente.',
            'data' => DB::table('local')->where('id', $id)->first(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $local = DB::table('local')->where('id', $id)->first();

        if (!$local) {
            return response()->json([
                'success' => false,
                'message' => 'Local no encontrado.',
            ], 404);
        }

        $bloqueo = $this->verificarAlmacenesActivos($id);

        if ($bloqueo) {
            return $bloqueo;
        }

        DB::table('local')->where('id', $id)->update([
            'estado' => 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Local desactivado correctamente. No se eliminaron sus datos.',
            'data' => DB::table('local')->where('id', $id)->first(),
        ]);
    }

    private function verificarAlmacenesActivos(int $idLocal): ?JsonResponse
    {
        $tieneAlmacenesActivos = DB::table('almacenes')
            ->where('id_local', $idLocal)
            ->where('estado', 1)
            ->exists();

        if ($tieneAlmacenesActivos) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede desactivar el local porque tiene almacenes activos. Desactive primero sus almacenes.',
            ], 409);
        }

        return null;
    }
}
