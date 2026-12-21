<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarVentaRequest;
use App\Models\Venta;
use App\Services\VentaService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VentaAdminController extends Controller
{
    public function __construct(
        private VentaService $ventaService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Venta::query();

        if ($request->filled('id_cliente')) {
            $query->where('id_cliente', $request->id_cliente);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('desde')) {
            $query->whereDate('fecha', '>=', $request->desde);
        }

        if ($request->filled('hasta')) {
            $query->whereDate('fecha', '<=', $request->hasta);
        }

        $ventas = $query
            ->orderByDesc('fecha')
            ->orderByDesc('codigo')
            ->paginate($request->integer('per_page', 50));

        return response()->json([
            'success' => true,
            'data' => $ventas,
        ]);
    }


    public function show(int $id): JsonResponse
    {
        $venta = Venta::with('detalles')->find($id);

        if (!$venta) {
            return response()->json([
                'success' => false,
                'message' => 'Venta no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $venta,
        ]);
    }


    public function store(RegistrarVentaRequest $request): JsonResponse
    {
        try {
            $venta = $this->ventaService->registrar($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Venta guardada correctamente.',
                'data' => $venta,
            ], 201);
        } catch (Exception $e) {
            // El mensaje de negocio (stock insuficiente, código duplicado, etc.)
            // sí se expone porque es información útil para el usuario final.
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}