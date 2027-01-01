<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendedorAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('vendedores');

        if ($request->filled('q') || $request->filled('buscar')) {
            $texto = trim((string) $request->input('q', $request->input('buscar')));
            $query->where(function ($q) use ($texto) {
                $q->where('nombre', 'like', "%{$texto}%")
                  ->orWhere('telefono', 'like', "%{$texto}%");
            });
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderBy('nombre')->get(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $vendedor = DB::table('vendedores')->where('id', $id)->first();
        if (!$vendedor) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 404);
        }
        return response()->json(['success' => true, 'data' => $vendedor]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'direccion' => ['required', 'string', 'max:100'],
            'telefono' => ['required', 'string', 'max:50'],
        ]);

        $id = DB::table('vendedores')->insertGetId($datos);

        return response()->json([
            'success' => true,
            'message' => 'Vendedor creado correctamente.',
            'data' => DB::table('vendedores')->where('id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!DB::table('vendedores')->where('id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 404);
        }

        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:100'],
            'direccion' => ['sometimes', 'required', 'string', 'max:100'],
            'telefono' => ['sometimes', 'required', 'string', 'max:50'],
        ]);

        if ($datos) {
            DB::table('vendedores')->where('id', $id)->update($datos);
        }

        return response()->json([
            'success' => true,
            'message' => 'Vendedor actualizado correctamente.',
            'data' => DB::table('vendedores')->where('id', $id)->first(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        if (!DB::table('vendedores')->where('id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 404);
        }

        $enUso = DB::table('ventas')->where('id_vendedor', $id)->exists()
            || DB::table('pedidos')->where('vendedor_id', $id)->exists();

        if ($enUso) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar el vendedor porque tiene ventas o pedidos asociados.',
            ], 409);
        }

        DB::table('vendedores')->where('id', $id)->delete();

        return response()->json(['success' => true, 'message' => 'Vendedor eliminado correctamente.']);
    }
}
