<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KardexAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = DB::table('kardex as k')->leftJoin('productos as p', 'p.id', '=', 'k.id_producto')->leftJoin('almacenes as a', 'a.id', '=', 'k.id_almacen')->select('k.*', 'p.precio_venta', 'a.nombre as almacen_nombre');
        if ($request->filled('id_producto')) $q->where('k.id_producto', $request->integer('id_producto'));
        if ($request->filled('id_almacen')) $q->where('k.id_almacen', $request->integer('id_almacen'));
        if ($request->filled('movto')) $q->where('k.movto', $request->input('movto'));
        if ($request->filled('fecha_desde')) $q->whereDate('k.fecha', '>=', $request->input('fecha_desde'));
        if ($request->filled('fecha_hasta')) $q->whereDate('k.fecha', '<=', $request->input('fecha_hasta'));
        if ($request->filled('buscar')) { $term = trim($request->input('buscar')); $q->where(fn($w) => $w->where('k.cod_producto', 'like', "%{$term}%")->orWhere('k.descripcion', 'like', "%{$term}%")); }
        return response()->json(['success' => true, 'data' => $q->orderByDesc('k.fecha')->orderByDesc('k.id')->paginate(min(max($request->integer('per_page', 30), 1), 100))]);
    }

    public function show(int $id): JsonResponse
    {
        $row = DB::table('kardex as k')->leftJoin('productos as p', 'p.id', '=', 'k.id_producto')->leftJoin('almacenes as a', 'a.id', '=', 'k.id_almacen')->where('k.id', $id)->select('k.*', 'p.precio_venta', 'a.nombre as almacen_nombre')->first();
        if (!$row) return response()->json(['success' => false, 'message' => 'Registro Kardex no encontrado.'], 404);
        return response()->json(['success' => true, 'data' => $row]);
    }
}
