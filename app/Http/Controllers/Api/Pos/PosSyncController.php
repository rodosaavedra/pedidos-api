<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Pos\ProductoPos;
use App\Models\Pos\InventarioPos;
use App\Models\PosSyncLog;
use App\Models\Categoria;
use App\Models\Proveedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Throwable;

class PosSyncController extends Controller
{
    /**
     * Sincronización general.
     */
  /*  public function sync(): JsonResponse
    {
        try {

            $productos = $this->sincronizarProductosInterno();

            $inventario = $this->sincronizarInventarioInterno();

            return response()->json([
                'ok' => true,
                'mensaje' => 'Sincronización completada correctamente',
                'productos' => $productos,
                'inventario' => $inventario,
            ]);

        } catch (Throwable $e) {

            return response()->json([
                'ok' => false,
                'mensaje' => 'Error durante la sincronización',
                'error' => $e->getMessage(),
            ], 500);
        }
    }*/

public function sync(): JsonResponse
{
    $inicio = now();

    try {

        $productos = $this->sincronizarProductosInterno();

        $inventario = $this->sincronizarInventarioInterno();

        PosSyncLog::create([
            'tipo' => 'general',
            'fecha_inicio' => $inicio,
            'fecha_fin' => now(),

            'creados' =>
                ($productos['creados'] ?? 0)
                +
                ($inventario['creados'] ?? 0),

            'actualizados' =>
                ($productos['actualizados'] ?? 0)
                +
                ($inventario['actualizados'] ?? 0),

            'omitidos' =>
                ($productos['omitidos'] ?? 0)
                +
                ($inventario['omitidos_producto'] ?? 0)
                +
                ($inventario['omitidos_almacen'] ?? 0),

            'errores' => 0,

            'mensaje' =>
                'Sincronización completada correctamente',
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Sincronización completada correctamente',
            'productos' => $productos,
            'inventario' => $inventario,
            'fecha' => now(),
        ]);

    } catch (\Throwable $e) {

        PosSyncLog::create([
            'tipo' => 'general',
            'fecha_inicio' => $inicio,
            'fecha_fin' => now(),
            'errores' => 1,
            'mensaje' => $e->getMessage(),
        ]);

        return response()->json([
            'ok' => false,
            'mensaje' => 'Error durante la sincronización',
            'error' => $e->getMessage(),
        ], 500);
    }
}

public function estado(): JsonResponse
{
    $ultima = PosSyncLog::query()
        ->orderByDesc('id')
        ->first();

    return response()->json([
        'ok' => true,
        'data' => $ultima,
    ]);
}
    /**
     * Sincronizar únicamente productos.
     */
    public function productos(): JsonResponse
    {
        try {

            $resultado = $this->sincronizarProductosInterno();

            return response()->json([
                'ok' => true,
                'mensaje' => 'Productos sincronizados correctamente',
                'resultado' => $resultado,
            ]);

        } catch (Throwable $e) {

            return response()->json([
                'ok' => false,
                'mensaje' => 'Error al sincronizar productos',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    /**
     * Sincronizar únicamente inventario.
     */
    public function inventario(): JsonResponse
    {
        try {

            $resultado = $this->sincronizarInventarioInterno();

            return response()->json([
                'ok' => true,
                'mensaje' => 'Inventario sincronizado correctamente',
                'resultado' => $resultado,
            ]);

        } catch (Throwable $e) {

            return response()->json([
                'ok' => false,
                'mensaje' => 'Error al sincronizar inventario',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    /**
     * =====================================================
     * PRODUCTOS
     * =====================================================
     */
    private function sincronizarProductosInterno(): array
    {
        $creados = 0;
        $actualizados = 0;

        ProductoPos::query()
            ->orderBy('id')
            ->chunkById(200, function ($productos) use (
                &$creados,
                &$actualizados
            ) {

                foreach ($productos as $productoPos) {

                    /*
                     * IMPORTANTE:
                     *
                     * Aquí usamos el ID de Pos como
                     * referencia externa.
                     *
                     * No debemos perder la relación:
                     *
                     * pedidos-admin.producto
                     *        ↕
                     * db_Pos.productos
                     */

                    $producto = DB::table('productos')
                        ->where('Pos_id', $productoPos->id)
                        ->first();

                    $datos = [
                        'Pos_id' => $productoPos->id,

                        'codigo' => $productoPos->codigo,

                        'categoria_id' => $productoPos->id_categoria,

                        'proveedor_id' => $productoPos->id_proveedor,

                        'descripcion' => $productoPos->descripcion,

                         'precio' => $productoPos->precio_venta,

                        'activo' => (int) $productoPos->estado,

                        'updated_at' => now(),
                    ];

                    if ($producto) {

                        DB::table('productos')
                            ->where('id', $producto->id)
                            ->update($datos);

                        $actualizados++;

                    } else {

                        $datos['created_at'] = now();

                        DB::table('productos')
                            ->insert($datos);

                        $creados++;
                    }
                }
            });

        return [
            'creados' => $creados,
            'actualizados' => $actualizados,
        ];
    }


    /**
     * =====================================================
     * INVENTARIO
     * =====================================================
     */
    private function sincronizarInventarioInterno(): array
    {
        $creados = 0;
        $actualizados = 0;

        InventarioPos::query()
            ->where('estado', 1)
            ->orderBy('id')
            ->chunkById(200, function ($items) use (
                &$creados,
                &$actualizados
            ) {

                foreach ($items as $item) {

                    /*
                     * Buscamos el producto local mediante
                     * el ID original de Pos.
                     */

                    $producto = DB::table('productos')
                        ->where('Pos_id', $item->id_producto)
                        ->first();

                    if (!$producto) {

                        /*
                         * Si el producto todavía no fue
                         * sincronizado, no creamos un
                         * inventario huérfano.
                         */

                        continue;
                    }


                    /*
                     * Buscamos el almacén local.
                     */

                    $almacen = DB::table('almacenes')
                        ->where('Pos_id', $item->id_almacen)
                        ->first();

                    if (!$almacen) {

                        continue;
                    }


                    /*
                     * Buscamos el inventario local.
                     */

                    $inventario = DB::table('inventarios')
                        ->where('producto_id', $producto->id)
                        ->where('almacen_id', $almacen->id)
                        ->first();


                    if ($inventario) {

                        /*
                         * SOLAMENTE ACTUALIZAMOS CANTIDAD.
                         *
                         * NO TOCAMOS:
                         *
                         * cantidad_reservada
                         */

                        DB::table('inventarios')
                            ->where('id', $inventario->id)
                            ->update([
                                'cantidad' => $item->stock,
                                'updated_at' => now(),
                            ]);

                        $actualizados++;

                    } else {

                        DB::table('inventarios')
                            ->insert([
                                'Pos_id' => $item->id,
                                'producto_id' => $producto->id,
                                'almacen_id' => $almacen->id,

                                'local_id' =>
                                    $almacen->local_id ?? null,

                                'vendedor_id' => null,

                                'cantidad' => $item->stock,

                                'cantidad_reservada' => 0,

                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);

                        $creados++;
                    }
                }
            });

        return [
            'creados' => $creados,
            'actualizados' => $actualizados,
        ];
    }

    public function categorias()
    {
        try {

            /*
            |--------------------------------------------------------------------------
            | LEER CATEGORÍAS DESDE LA BD POS
            |--------------------------------------------------------------------------
            */

            $categoriasPos = DB::connection('Pos')
                ->table('categorias')
                ->get();


            $insertadas = 0;
            $actualizadas = 0;


            /*
            |--------------------------------------------------------------------------
            | SINCRONIZAR HACIA pedidos_db
            |--------------------------------------------------------------------------
            */

            foreach ($categoriasPos as $categoriaPos) {

                /*
                |--------------------------------------------------------------------------
                | BUSCAR POR ID DEL POS
                |--------------------------------------------------------------------------
                */

                $categoriaLocal = Categoria::where(
                    'Pos_id',
                    $categoriaPos->id
                )->first();


                /*
                |--------------------------------------------------------------------------
                | DATOS A GUARDAR
                |--------------------------------------------------------------------------
                */

                $datos = [

                    'Pos_id' =>
                        $categoriaPos->id,

                    'nombre' =>
                        $categoriaPos->categoria,

                    'descripcion' =>
                        $categoriaPos->categoria,

                    'activo' => 1,

                ];


                /*
                |--------------------------------------------------------------------------
                | INSERTAR
                |--------------------------------------------------------------------------
                */

                if (!$categoriaLocal) {

                    Categoria::create($datos);

                    $insertadas++;

                }

                /*
                |--------------------------------------------------------------------------
                | ACTUALIZAR
                |--------------------------------------------------------------------------
                */

                else {

                    $categoriaLocal->update($datos);

                    $actualizadas++;

                }
            }


            /*
            |--------------------------------------------------------------------------
            | RESPUESTA
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'ok' => true,

                'mensaje' =>
                    'Categorías sincronizadas correctamente.',

                'total_pos' =>
                    $categoriasPos->count(),

                'insertadas' =>
                    $insertadas,

                'actualizadas' =>
                    $actualizadas,

            ]);

        } catch (\Throwable $e) {

            return response()->json([

                'ok' => false,

                'mensaje' =>
                    'Error durante la sincronización de categorías.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }

    public function proveedores()
    {
        try {

            /*
            |--------------------------------------------------------------------------
            | LEER PROVEEDORES DESDE LA BD POS
            |--------------------------------------------------------------------------
            */

            $proveedoresPos = DB::connection('Pos')
                ->table('proveedores')
                ->get();


            $insertados = 0;
            $actualizados = 0;


            /*
            |--------------------------------------------------------------------------
            | SINCRONIZAR HACIA pedidos_db
            |--------------------------------------------------------------------------
            */

            foreach ($proveedoresPos as $proveedorPos) {

                /*
                |--------------------------------------------------------------------------
                | BUSCAR POR ID DEL POS
                |--------------------------------------------------------------------------
                */

                $proveedorLocal = Proveedor::where(
                    'Pos_id',
                    $proveedorPos->id
                )->first();


                /*
                |--------------------------------------------------------------------------
                | DATOS DEL PROVEEDOR
                |--------------------------------------------------------------------------
                */

                $datos = [

                    'Pos_id' =>
                        $proveedorPos->id,

                    'nombre' =>
                        $proveedorPos->nombre,

                    'activo' => 1,

                ];


                /*
                |--------------------------------------------------------------------------
                | INSERTAR
                |--------------------------------------------------------------------------
                */

                if (!$proveedorLocal) {

                    Proveedor::create($datos);

                    $insertados++;

                }


                /*
                |--------------------------------------------------------------------------
                | ACTUALIZAR
                |--------------------------------------------------------------------------
                */

                else {

                    $proveedorLocal->update($datos);

                    $actualizados++;

                }
            }


            /*
            |--------------------------------------------------------------------------
            | RESPUESTA
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'ok' => true,

                'mensaje' =>
                    'Proveedores sincronizados correctamente.',

                'total_pos' =>
                    $proveedoresPos->count(),

                'insertados' =>
                    $insertados,

                'actualizados' =>
                    $actualizados,

            ]);

        } catch (\Throwable $e) {

            return response()->json([

                'ok' => false,

                'mensaje' =>
                    'Error durante la sincronización de proveedores.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }

}