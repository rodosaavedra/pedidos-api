<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarCompraRequest;
use App\Models\Compra;
use App\Services\CompraService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompraAdminController extends Controller
{
    public function __construct(
        private CompraService $compraService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Compra::query();

        if ($request->filled('id_proveedor')) {
            $query->where('id_proveedor', $request->id_proveedor);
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

        $compras = $query
            ->orderByDesc('fecha')
            ->orderByDesc('codigo')
            ->paginate($request->integer('per_page', 50));

        return response()->json([
            'success' => true,
            'data' => $compras,
        ]);
    }


    public function show(int $id): JsonResponse
    {
        $compra = Compra::with('detalles')->find($id);

        if (!$compra) {
            return response()->json([
                'success' => false,
                'message' => 'Compra no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $compra,
        ]);
    }


    public function store(RegistrarCompraRequest $request): JsonResponse
    {
        try {
            $compra = $this->compraService->registrar($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Compra guardada correctamente.',
                'data' => $compra,
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}