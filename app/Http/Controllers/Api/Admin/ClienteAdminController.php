<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClienteAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 50);
        $perPage = max(1, min($perPage, 500));

        $buscar = trim((string) $request->input('buscar', ''));

        $consulta = Cliente::query()
            ->select([
                'id',
                'nombre',
                'documento',
                'email',
                'telefono',
                'direccion',
                'fecha_nacimiento',
                'compras',
                'deuda',
                'limite_deuda',
                'estado'
            ])
            ->where('estado', 1);

        if ($buscar !== '') {
            $consulta->where(function ($query) use ($buscar) {
                $query->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('documento', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('telefono', 'like', "%{$buscar}%");
            });
        }

        $clientes = $consulta
            ->orderBy('nombre')
            ->paginate($perPage);

        return response()->json($clientes);
    }

    public function show(int $id): JsonResponse
    {
        $cliente = Cliente::where('estado', 1)->find($id);

        if (!$cliente) {
            return response()->json([
                'message' => 'Cliente no encontrado.'
            ], 404);
        }

        return response()->json($cliente);
    }
}
