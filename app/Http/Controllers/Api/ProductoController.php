<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductoResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProductoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $productos = DB::table('productos')
            ->leftJoin('categorias', 'categorias.id', '=', 'productos.id_categoria')
            ->leftJoin('marcas', 'marcas.id', '=', 'productos.id_marca')
            ->where('productos.estado', 1)
            ->when($request->filled('categoria_id'), function ($query) use ($request) {
                $query->where('productos.id_categoria', $request->integer('categoria_id'));
            })
            ->when($request->filled('marca_id'), function ($query) use ($request) {
                $query->where('productos.id_marca', $request->integer('marca_id'));
            })
            ->when($request->filled('buscar'), function ($query) use ($request) {
                $buscar = trim($request->input('buscar'));
                $query->where(function ($q) use ($buscar) {
                    $q->where('productos.codigo', 'like', "%{$buscar}%")
                      ->orWhere('productos.descripcion', 'like', "%{$buscar}%");
                });
            })
            ->select(
                'productos.id',
                'productos.codigo',
                'productos.descripcion',
                'productos.precio_venta',
                'productos.imagen',
                'productos.id_categoria',
                'productos.id_marca',
                'categorias.categoria as categoria_nombre',
                'marcas.nombre as marca_nombre'
            )
            ->selectSub(
                DB::table('inventario')
                    ->selectRaw('COALESCE(SUM(stock), 0)')
                    ->whereColumn('inventario.id_producto', 'productos.id')
                    ->where('inventario.estado', 1),
                'stock_total'
            )
            ->orderBy('productos.descripcion')
            ->paginate(20);

        return ProductoResource::collection($productos);
    }
}
