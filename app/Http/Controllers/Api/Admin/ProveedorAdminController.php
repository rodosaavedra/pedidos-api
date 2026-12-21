<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProveedorAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Proveedor::query();

        if ($request->filled('buscar')) {
            $buscar = trim($request->buscar);

            $query->where(function ($q) use ($buscar) {
                $q->where('nombre', 'LIKE', "%{$buscar}%")
                  ->orWhere('contacto', 'LIKE', "%{$buscar}%")
                  ->orWhere('telefono', 'LIKE', "%{$buscar}%")
                  ->orWhere('email', 'LIKE', "%{$buscar}%");
            });
        }

        if ($request->filled('activo')) {
            $query->where(
                'activo',
                filter_var($request->activo, FILTER_VALIDATE_BOOLEAN)
            );
        }

        $proveedores = $query
            ->orderBy('nombre')
            ->paginate($request->integer('per_page', 100));

        return response()->json([
            'success' => true,
            'data' => $proveedores,
        ]);
    }


    public function show(int $id): JsonResponse
    {
        $proveedor = Proveedor::find($id);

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
        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:150',
                'unique:proveedores,nombre',
            ],

            'contacto' => [
                'nullable',
                'string',
                'max:150',
            ],

            'telefono' => [
                'nullable',
                'string',
                'max:20',
            ],

            'email' => [
                'nullable',
                'email',
                'max:150',
            ],

            'direccion' => [
                'nullable',
                'string',
                'max:255',
            ],

            'activo' => [
                'nullable',
                'boolean',
            ],
        ]);

        $proveedor = Proveedor::create([
            'nombre' => $datos['nombre'],
            'contacto' => $datos['contacto'] ?? null,
            'telefono' => $datos['telefono'] ?? null,
            'email' => $datos['email'] ?? null,
            'direccion' => $datos['direccion'] ?? null,
            'activo' => $datos['activo'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Proveedor creado correctamente.',
            'data' => $proveedor,
        ], 201);
    }


    public function update(Request $request, int $id): JsonResponse
    {
        $proveedor = Proveedor::find($id);

        if (!$proveedor) {
            return response()->json([
                'success' => false,
                'message' => 'Proveedor no encontrado.',
            ], 404);
        }

        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:150',
                'unique:proveedores,nombre,' . $proveedor->id,
            ],

            'contacto' => [
                'nullable',
                'string',
                'max:150',
            ],

            'telefono' => [
                'nullable',
                'string',
                'max:20',
            ],

            'email' => [
                'nullable',
                'email',
                'max:150',
            ],

            'direccion' => [
                'nullable',
                'string',
                'max:255',
            ],

            'activo' => [
                'required',
                'boolean',
            ],
        ]);

        $proveedor->update($datos);

        return response()->json([
            'success' => true,
            'message' => 'Proveedor actualizado correctamente.',
            'data' => $proveedor,
        ]);
    }


    public function cambiarEstado(int $id): JsonResponse
    {
        $proveedor = Proveedor::find($id);

        if (!$proveedor) {
            return response()->json([
                'success' => false,
                'message' => 'Proveedor no encontrado.',
            ], 404);
        }

        $proveedor->activo = !$proveedor->activo;
        $proveedor->save();

        return response()->json([
            'success' => true,
            'message' => $proveedor->activo
                ? 'Proveedor activado.'
                : 'Proveedor desactivado.',
            'data' => $proveedor,
        ]);
    }
}