<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CategoriaController extends Controller
{
    public function index(): JsonResponse
    {
        $categorias = DB::table('categorias')
            ->orderBy('categoria')
            ->get(['id', 'categoria'])
            ->map(fn ($item) => [
                'id' => $item->id,
                'nombre' => $item->categoria,
                'categoria' => $item->categoria,
            ]);

        return response()->json(['data' => $categorias]);
    }
}
