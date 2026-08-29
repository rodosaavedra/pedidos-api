<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\Pos\Cotiza;
use App\Models\Pos\DlleCotiza;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosVentaController extends Controller
{
    public function generar(Request $request, int $pedidoId)
    {
        $request->validate([
            'metodo_pago' =>
                'required|in:efectivo,credito',
        ]);


        return DB::connection('vargas')
            ->transaction(function () use (
                $pedidoId,
                $request
            ) {

                $pedido = Pedido::with([
                    'reservas.producto',
                    'reservas.almacen',
                    'reservas.vendedor',
                ])
                ->findOrFail($pedidoId);


                /*
                 * La venta se genera una sola vez.
                 */

                $reservas = $pedido->reservas()
                    ->where('generado', true)
                    ->get();


                if ($reservas->isEmpty()) {

                    abort(
                        422,
                        'El pedido no tiene productos generados.'
                    );
                }


                /*
                 * Verificar que todavía no exista
                 * una venta POS relacionada.
                 */

                if ($pedido->pos_venta_id) {

                    abort(
                        422,
                        'El pedido ya tiene una venta POS.'
                    );
                }


                $primera = $reservas->first();


                $codigo = $this->siguienteCodigo();


                $total = $pedido->total;


                $venta = DB::connection('vargas')
                    ->table('ventas')
                    ->insertGetId([

                        'codigo' => $codigo,

                        'id_cliente' =>
                            $pedido->cliente_pos_id,

                        'id_vendedor' =>
                            $primera->vendedor?->vargas_id
                            ?? 0,

                        'productos' =>
                            json_encode([]),

                        'impuesto' => 0,

                        'neto' => $total,

                        'total' => $total,

                        'metodo_pago' =>
                            $request->metodo_pago,

                        'fecha' =>
                            now()->toDateString(),

                        'id_local' =>
                            $primera->local_id,

                        'id_almacen' =>
                            $primera->almacen->vargas_id,

                        'anticipo' => 0,

                        'saldo' => $total,

                        'pagado' =>
                            $request->metodo_pago === 'efectivo'
                                ? 0
                                : 0,

                        'estado' => 1,

                        'glosa' =>
                            'Venta generada desde pedidos-admin',

                        'descuento' => 0,

                        'desc_porc' => 0,

                        /*
                         * VENTA DIFERIDA
                         */
                        'dif' => 1,

                        /*
                         * TODAVÍA NO ENTREGADA
                         */
                        'entregado' => 0,

                        'cotiza' => 0,

                        'estado_pago' =>
                            $request->metodo_pago,
                    ]);


                /*
                 * Guardar detalles.
                 */

                $productos = [];


                foreach ($reservas as $index => $reserva) {

                    $detalle = $pedido->detalles
                        ->firstWhere(
                            'producto_id',
                            $reserva->producto_id
                        );


                    $precio =
                        $detalle->precio ?? 0;


                    $importe =
                        $reserva->cantidad * $precio;


                    DB::connection('vargas')
                        ->table('dllevtadif')
                        ->insert([
                            'id_venta' => $venta,

                            'id_dlle' =>
                                $detalle->id ?? 0,

                            'id_producto' =>
                                $reserva->producto->codigo,

                            'descripcion' =>
                                $reserva->producto->descripcion,

                            'cantidad' =>
                                $reserva->cantidad,

                            'cant_rest' =>
                                $reserva->cantidad,

                            'cant_ent' => 0,

                            'entregado' => 0,

                            'estado' => 1,
                        ]);


                    $productos[] = [
                        'id' =>
                            $reserva->producto->id,

                        'codigo' =>
                            $reserva->producto->codigo,

                        'descripcion' =>
                            $reserva->producto->descripcion,

                        'cantidad' =>
                            $reserva->cantidad,

                        'precio' =>
                            $precio,

                        'total' =>
                            $importe,
                    ];
                }


                DB::connection('vargas')
                    ->table('ventas')
                    ->where('id', $venta)
                    ->update([
                        'productos' =>
                            json_encode($productos),

                        'cotiza' =>
                            $venta,
                    ]);


                /*
                 * Guardamos relación en pedidos_db.
                 */

                $pedido->update([
                    'pos_venta_id' => $venta,
                ]);


                return response()->json([
                    'ok' => true,
                    'mensaje' =>
                        'Venta diferida generada correctamente.',

                    'venta_id' => $venta,

                    'codigo' => $codigo,

                    'dif' => 1,

                    'entregado' => 0,
                ]);
            });
    }


    private function siguienteCodigo(): int
    {
        $ultimo = DB::connection('vargas')
            ->table('ventas')
            ->max('codigo');

        return ((int) $ultimo) + 1;
    }
}