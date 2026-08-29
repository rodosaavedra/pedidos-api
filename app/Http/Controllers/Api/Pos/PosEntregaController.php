<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosEntregaController extends Controller
{
    public function entregar(
        int $ventaId,
        Request $request
    ) {

        $request->validate([
            'productos' => 'required|array|min:1',

            'productos.*.id_producto' =>
                'required',

            'productos.*.cantidad' =>
                'required|numeric|min:0.01',
        ]);


        return DB::connection('vargas')
            ->transaction(function () use (
                $ventaId,
                $request
            ) {

                $venta = DB::connection('vargas')
                    ->table('ventas')
                    ->where('id', $ventaId)
                    ->lockForUpdate()
                    ->first();


                if (!$venta) {

                    abort(
                        404,
                        'Venta no encontrada.'
                    );
                }


                $detalles =
                    DB::connection('vargas')
                        ->table('dllevtadif')
                        ->where(
                            'id_venta',
                            $ventaId
                        )
                        ->where('estado', 1)
                        ->get();


                foreach (
                    $request->productos
                    as $item
                ) {

                    $detalle = $detalles
                        ->firstWhere(
                            'id_producto',
                            $item['id_producto']
                        );


                    if (!$detalle) {
                        abort(
                            422,
                            'Producto no pertenece a la venta.'
                        );
                    }


                    $cantidad =
                        (float) $item['cantidad'];


                    if (
                        $cantidad >
                        (float) $detalle->cant_rest
                    ) {

                        abort(
                            422,
                            'La cantidad supera la pendiente.'
                        );
                    }


                    $nuevoRestante =
                        $detalle->cant_rest
                        - $cantidad;


                    $nuevaEntregada =
                        $detalle->cant_ent
                        + $cantidad;


                    DB::connection('vargas')
                        ->table('dllevtadif')
                        ->where(
                            'id',
                            $detalle->id
                        )
                        ->update([
                            'cant_rest' =>
                                $nuevoRestante,

                            'cant_ent' =>
                                $nuevaEntregada,

                            'entregado' =>
                                $nuevoRestante <= 0
                                    ? 1
                                    : 0,
                        ]);


                    /*
                     * Aquí generaremos el Kardex.
                     */
                }


                $pendientes =
                    DB::connection('vargas')
                        ->table('dllevtadif')
                        ->where(
                            'id_venta',
                            $ventaId
                        )
                        ->where('estado', 1)
                        ->where(
                            'cant_rest',
                            '>',
                            0
                        )
                        ->count();


                if ($pendientes === 0) {

                    DB::connection('vargas')
                        ->table('ventas')
                        ->where('id', $ventaId)
                        ->update([
                            'entregado' => 1,
                        ]);
                }


                return [
                    'ok' => true,
                    'venta_id' => $ventaId,
                    'entregado' =>
                        $pendientes === 0,
                ];
            });
    }
}