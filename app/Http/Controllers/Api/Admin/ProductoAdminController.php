<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductoAdminController extends Controller
{
    private function consulta()
    {
        return DB::table('productos')
            ->leftJoin('categorias', 'categorias.id', '=', 'productos.id_categoria')
            ->leftJoin('marcas', 'marcas.id', '=', 'productos.id_marca')
            ->select(
                'productos.*',
                'categorias.categoria as categoria_nombre',
                'marcas.nombre as marca_nombre'
            );
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->consulta();

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));
            $query->where(function ($q) use ($buscar) {
                $q->where('productos.codigo', 'like', "%{$buscar}%")
                  ->orWhere('productos.descripcion', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('categoria_id') || $request->filled('id_categoria')) {
            $query->where('productos.id_categoria', $request->input('id_categoria', $request->input('categoria_id')));
        }
        if ($request->filled('marca_id') || $request->filled('id_marca')) {
            $query->where('productos.id_marca', $request->input('id_marca', $request->input('marca_id')));
        }
        if ($request->filled('activo')) {
            $query->where('productos.estado', $request->boolean('activo') ? 1 : 0);
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderBy('productos.descripcion')
                ->paginate(min(max($request->integer('per_page', 100), 1), 200)),
        ]);
    }

    public function buscar(Request $request): JsonResponse
    {
        $buscar = trim($request->input('buscar', ''));
        if ($buscar === '') {
            return response()->json(['success' => true, 'data' => []]);
        }

        $data = $this->consulta()
            ->where('productos.estado', 1)
            ->where(function ($q) use ($buscar) {
                $q->where('productos.codigo', 'like', "%{$buscar}%")
                  ->orWhere('productos.descripcion', 'like', "%{$buscar}%");
            })
            ->orderBy('productos.descripcion')
            ->limit(100)
            ->get();

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function show(int $id): JsonResponse
    {
        $producto = $this->consulta()->where('productos.id', $id)->first();
        if (!$producto) {
            return response()->json(['success' => false, 'message' => 'Producto no encontrado.'], 404);
        }

        $producto->inventarios = DB::table('inventario')
            ->leftJoin('almacenes', 'almacenes.id', '=', 'inventario.id_almacen')
            ->leftJoin('local', 'local.id', '=', 'inventario.id_local')
            ->where('inventario.id_producto', $id)
            ->select('inventario.*', 'almacenes.nombre as almacen_nombre', 'local.nombre as local_nombre')
            ->get();

        return response()->json(['success' => true, 'data' => $producto]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:255', 'unique:productos,codigo'],
            'descripcion' => ['required', 'string', 'max:255'],
            'id_categoria' => ['required', 'integer', 'exists:categorias,id'],
            'categoria_id' => ['sometimes', 'integer', 'exists:categorias,id'],
            'id_marca' => ['nullable', 'integer', 'exists:marcas,id'],
            'marca_id' => ['sometimes', 'nullable', 'integer', 'exists:marcas,id'],
            'id_proveedor' => ['required', 'integer', 'exists:proveedores,id'],
            'precio_compra' => ['nullable', 'numeric', 'min:0'],
            'precio_venta' => ['required', 'numeric', 'min:0'],
            'precio_comprasus' => ['nullable', 'numeric', 'min:0'],
            'precio_ventasus' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'imagen' => ['nullable', 'string'],
            'estado' => ['nullable', 'integer', 'in:0,1'],
            'activo' => ['sometimes', 'boolean'],
            'marca' => ['nullable', 'string', 'max:255'],
            'industria' => ['nullable', 'string', 'max:255'],
            'fmsi' => ['nullable', 'string', 'max:255'],
            'lista1' => ['nullable', 'numeric'],
            'lista2' => ['nullable', 'numeric'],
            'lista3' => ['nullable', 'numeric'],
            'diamexterno' => ['nullable', 'integer'],
            'diamcubo' => ['nullable', 'integer'],
            'nrodiente' => ['nullable', 'integer'],
            'nvocodigo' => ['nullable', 'string', 'max:255'],
            'kind' => ['nullable', 'integer'],
        ]);

        $datos['id_categoria'] = $datos['id_categoria'] ?? $datos['categoria_id'];
        $datos['id_marca'] = $datos['id_marca'] ?? $datos['marca_id'] ?? null;
        $datos['estado'] = $datos['estado'] ?? (isset($datos['activo']) ? (int) $datos['activo'] : 1);
        unset($datos['categoria_id'], $datos['marca_id'], $datos['activo']);
        $datos['precio_compra'] = $datos['precio_compra'] ?? 0;
        $datos['precio_comprasus'] = $datos['precio_comprasus'] ?? 0;
        $datos['precio_ventasus'] = $datos['precio_ventasus'] ?? 0;
        $datos['stock'] = $datos['stock'] ?? 0;
        $datos['kind'] = $datos['kind'] ?? 1;
        $datos['fecha'] = now();

        $id = DB::table('productos')->insertGetId($datos);

        return response()->json([
            'success' => true,
            'message' => 'Producto creado correctamente.',
            'data' => $this->consulta()->where('productos.id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!DB::table('productos')->where('id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Producto no encontrado.'], 404);
        }

        $datos = $request->validate([
            'codigo' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('productos', 'codigo')->ignore($id)],
            'descripcion' => ['sometimes', 'required', 'string', 'max:255'],
            'id_categoria' => ['sometimes', 'required', 'integer', 'exists:categorias,id'],
            'categoria_id' => ['sometimes', 'integer', 'exists:categorias,id'],
            'id_marca' => ['sometimes', 'nullable', 'integer', 'exists:marcas,id'],
            'marca_id' => ['sometimes', 'nullable', 'integer', 'exists:marcas,id'],
            'id_proveedor' => ['sometimes', 'required', 'integer', 'exists:proveedores,id'],
            'precio_compra' => ['sometimes', 'numeric', 'min:0'],
            'precio_venta' => ['sometimes', 'required', 'numeric', 'min:0'],
            'precio_comprasus' => ['sometimes', 'numeric', 'min:0'],
            'precio_ventasus' => ['sometimes', 'numeric', 'min:0'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'imagen' => ['nullable', 'string'],
            'estado' => ['sometimes', 'integer', 'in:0,1'],
            'activo' => ['sometimes', 'boolean'],
            'marca' => ['nullable', 'string', 'max:255'],
            'industria' => ['nullable', 'string', 'max:255'],
            'fmsi' => ['nullable', 'string', 'max:255'],
            'lista1' => ['nullable', 'numeric'],
            'lista2' => ['nullable', 'numeric'],
            'lista3' => ['nullable', 'numeric'],
            'diamexterno' => ['nullable', 'integer'],
            'diamcubo' => ['nullable', 'integer'],
            'nrodiente' => ['nullable', 'integer'],
            'nvocodigo' => ['nullable', 'string', 'max:255'],
            'kind' => ['sometimes', 'integer'],
        ]);

        if (isset($datos['categoria_id']) && !isset($datos['id_categoria'])) $datos['id_categoria'] = $datos['categoria_id'];
        if (array_key_exists('marca_id', $datos) && !array_key_exists('id_marca', $datos)) $datos['id_marca'] = $datos['marca_id'];
        if (isset($datos['activo']) && !isset($datos['estado'])) $datos['estado'] = (int) $datos['activo'];
        unset($datos['categoria_id'], $datos['marca_id'], $datos['activo']);

        if ($datos) {
            $datos['fecha'] = now();
            DB::table('productos')->where('id', $id)->update($datos);
        }

        return response()->json([
            'success' => true,
            'message' => 'Producto actualizado correctamente.',
            'data' => $this->consulta()->where('productos.id', $id)->first(),
        ]);
    }

    public function cambiarEstado(int $id): JsonResponse
    {
        $producto = DB::table('productos')->where('id', $id)->first();
        if (!$producto) {
            return response()->json(['success' => false, 'message' => 'Producto no encontrado.'], 404);
        }

        DB::table('productos')->where('id', $id)->update([
            'estado' => $producto->estado ? 0 : 1,
            'fecha' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Estado del producto actualizado.',
            'data' => $this->consulta()->where('productos.id', $id)->first(),
        ]);
    }
}
