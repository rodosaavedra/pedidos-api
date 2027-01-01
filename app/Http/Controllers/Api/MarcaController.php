<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarcaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $marcas = DB::table('marcas')
            ->where('activo', 1)
            ->when($request->filled('proveedor_id'), function ($query) use ($request) {
                $query->where('proveedor_id', $request->integer('proveedor_id'));
            })
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'imagen', 'proveedor_id']);

        return response()->json(['data' => $marcas]);
    }
}
