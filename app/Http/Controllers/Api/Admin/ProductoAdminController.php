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

    private function normalizarDatos(Request $request): void
    {
        if (!$request->exists('id_categoria') && $request->exists('categoria_id')) {
            $request->merge([
                'id_categoria' => $request->input('categoria_id'),
            ]);
        }

        if (!$request->exists('id_marca') && $request->exists('marca_id')) {
            $request->merge([
                'id_marca' => $request->input('marca_id'),
            ]);
        }

        if (!$request->exists('estado') && $request->exists('activo')) {
            $request->merge([
                'estado' => $request->boolean('activo') ? 1 : 0,
            ]);
        }
    }

    private function reglasProducto(bool $actualizar = false, ?int $id = null): array
    {
        $codigo = [
            $actualizar ? 'sometimes' : 'required',
            'required',
            'string',
        ];

        if ($actualizar) {
            $codigo[] = Rule::unique('productos', 'codigo')->ignore($id);
        } else {
            $codigo[] = Rule::unique('productos', 'codigo');
        }

        return [
            'codigo' => $codigo,

            'descripcion' => [
                $actualizar ? 'sometimes' : 'required',
                'required',
                'string',
            ],

            'id_categoria' => [
                $actualizar ? 'sometimes' : 'required',
                'required',
                'integer',
                'exists:categorias,id',
            ],

            'id_marca' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:marcas,id',
            ],

            'id_proveedor' => [
                $actualizar ? 'sometimes' : 'required',
                'required',
                'integer',
                'exists:proveedores,id',
            ],

            'precio_compra' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'precio_venta' => [
                $actualizar ? 'sometimes' : 'required',
                'required',
                'numeric',
                'min:0',
            ],
            'precio_comprasus' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'precio_ventasus' => ['sometimes', 'nullable', 'numeric', 'min:0'],

            'imagen' => ['sometimes', 'nullable', 'string'],

            'estado' => ['sometimes', 'integer', 'in:0,1'],

            'marca' => ['sometimes', 'nullable', 'string', 'max:255'],
            'industria' => ['sometimes', 'nullable', 'string', 'max:255'],
            'fmsi' => ['sometimes', 'nullable', 'string', 'max:255'],

            'lista1' => ['sometimes', 'nullable', 'numeric'],
            'lista2' => ['sometimes', 'nullable', 'numeric'],
            'lista3' => ['sometimes', 'nullable', 'numeric'],

            'diamexterno' => ['sometimes', 'nullable', 'integer'],
            'diamcubo' => ['sometimes', 'nullable', 'integer'],
            'nrodiente' => ['sometimes', 'nullable', 'integer'],

            'nvocodigo' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kind' => ['sometimes', 'integer'],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->consulta();

        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));

            $query->where(function ($q) use ($buscar) {
                $q->where('productos.codigo', 'like', "%{$buscar}%")
                    ->orWhere('productos.descripcion', 'like', "%{$buscar}%")
                    ->orWhere('productos.marca', 'like', "%{$buscar}%")
                    ->orWhere('productos.nvocodigo', 'like', "%{$buscar}%");
            });
        }

        $categoriaId = $request->input(
            'id_categoria',
            $request->input('categoria_id')
        );

        if ($categoriaId !== null && $categoriaId !== '') {
            $query->where('productos.id_categoria', $categoriaId);
        }

        $marcaId = $request->input(
            'id_marca',
            $request->input('marca_id')
        );

        if ($marcaId !== null && $marcaId !== '') {
            $query->where('productos.id_marca', $marcaId);
        }

        if ($request->has('estado') && $request->input('estado') !== '') {
            $query->where('productos.estado', (int) $request->input('estado'));
        } elseif ($request->has('activo') && $request->input('activo') !== '') {
            $query->where(
                'productos.estado',
                $request->boolean('activo') ? 1 : 0
            );
        }

        $perPage = min(
            max($request->integer('per_page', 100), 1),
            200
        );

        $data = $query
            ->orderBy('productos.descripcion')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
    /*
    public function buscar(Request $request): JsonResponse
    {
        $buscar = trim($request->input('buscar', ''));

        if ($buscar === '') {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $data = $this->consulta()
            ->where('productos.estado', 1)
            ->where(function ($q) use ($buscar) {
                $q->where('productos.codigo', 'like', "%{$buscar}%")
                    ->orWhere('productos.descripcion', 'like', "%{$buscar}%")
                    ->orWhere('productos.nvocodigo', 'like', "%{$buscar}%");
            })
            ->orderBy('productos.descripcion')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }*/
    public function buscar(Request $request): JsonResponse
{
    $buscar = trim($request->input('buscar', ''));

    if ($buscar === '') {
        return response()->json([
            'success' => true,
            'data' => [],
        ]);
    }

    $idLocal = $request->integer('id_local');
    $idAlmacen = $request->integer('id_almacen');

    $query = $this->consulta()
        ->where('productos.estado', 1)
        ->where(function ($q) use ($buscar) {
            $q->where('productos.codigo', 'like', "%{$buscar}%")
                ->orWhere('productos.descripcion', 'like', "%{$buscar}%")
                ->orWhere('productos.nvocodigo', 'like', "%{$buscar}%");
        });

    if ($idLocal > 0 && $idAlmacen > 0) {
        $query->addSelect([
            'stock' => DB::table('inventario')
                ->selectRaw('COALESCE(SUM(inventario.stock), 0)')
                ->whereColumn(
                    'inventario.id_producto',
                    'productos.id'
                )
                ->where('inventario.id_local', $idLocal)
                ->where('inventario.id_almacen', $idAlmacen),
        ]);
    } else {
        $query->addSelect(DB::raw('0 AS stock'));
    }

    $data = $query
        ->orderBy('productos.descripcion')
        ->limit(100)
        ->get();

    return response()->json([
        'success' => true,
        'data' => $data,
    ]);
}
    public function show(int $id): JsonResponse
    {
        $producto = $this->consulta()
            ->where('productos.id', $id)
            ->first();

        if (!$producto) {
            return response()->json([
                'success' => false,
                'message' => 'Producto no encontrado.',
            ], 404);
        }

        $producto->inventarios = DB::table('inventario')
            ->leftJoin(
                'almacenes',
                'almacenes.id',
                '=',
                'inventario.id_almacen'
            )
            ->leftJoin(
                'local',
                'local.id',
                '=',
                'inventario.id_local'
            )
            ->where('inventario.id_producto', $id)
            ->select(
                'inventario.*',
                'almacenes.nombre as almacen_nombre',
                'local.nombre as local_nombre'
            )
            ->get();

        return response()->json([
            'success' => true,
            'data' => $producto,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizarDatos($request);

        $datos = $request->validate(
            $this->reglasProducto()
        );

        // Los valores iniciales de stock y contadores quedan bajo control de la BD.
        // El stock real por almacén se administra en la tabla inventario.

        $datos['precio_compra'] = $datos['precio_compra'] ?? 0;
        $datos['precio_comprasus'] = $datos['precio_comprasus'] ?? 0;
        $datos['precio_ventasus'] = $datos['precio_ventasus'] ?? 0;
        $datos['kind'] = $datos['kind'] ?? 1;
        $datos['estado'] = $datos['estado'] ?? 1;

        $id = DB::table('productos')->insertGetId($datos);

        return response()->json([
            'success' => true,
            'message' => 'Producto creado correctamente.',
            'data' => $this->consulta()
                ->where('productos.id', $id)
                ->first(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!DB::table('productos')->where('id', $id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Producto no encontrado.',
            ], 404);
        }

        $this->normalizarDatos($request);

        $datos = $request->validate(
            $this->reglasProducto(true, $id)
        );

        // Nunca modificar productos.stock desde este controlador.
        // Las existencias se modifican mediante movimientos de inventario.

        if (!empty($datos)) {
            DB::table('productos')
                ->where('id', $id)
                ->update($datos);
        }

        return response()->json([
            'success' => true,
            'message' => 'Producto actualizado correctamente.',
            'data' => $this->consulta()
                ->where('productos.id', $id)
                ->first(),
        ]);
    }

    public function cambiarEstado(int $id): JsonResponse
    {
        $producto = DB::table('productos')
            ->where('id', $id)
            ->first();

        if (!$producto) {
            return response()->json([
                'success' => false,
                'message' => 'Producto no encontrado.',
            ], 404);
        }

        $nuevoEstado = $producto->estado ? 0 : 1;

        DB::table('productos')
            ->where('id', $id)
            ->update([
                'estado' => $nuevoEstado,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Estado del producto actualizado correctamente.',
            'data' => $this->consulta()
                ->where('productos.id', $id)
                ->first(),
        ]);
    }
}
