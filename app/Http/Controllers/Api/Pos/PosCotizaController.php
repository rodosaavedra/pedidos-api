<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\PedidoReserva;
use App\Models\Pos\Cotiza;
use App\Models\Pos\DlleCotiza;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosCotizaController extends Controller
{
    public function generar(Request $request, int $pedidoId)
    {
        return DB::transaction(function () use (
            $pedidoId
        ) {

            $pedido = Pedido::with([
                'reservas.producto',
                'reservas.almacen',
                'reservas.vendedor',
            ])
            ->lockForUpdate()
            ->findOrFail($pedidoId);


            if ($pedido->estado !== 'entregado') {

                return response()->json([
                    'ok' => false,
                    'mensaje' =>
                        'El pedido debe estar entregado.'
                ], 422);
            }


            $reservas = $pedido->reservas
                ->where('generado', false);


            if ($reservas->isEmpty()) {

                return response()->json([
                    'ok' => false,
                    'mensaje' =>
                        'No existen reservas pendientes de generar.'
                ], 422);
            }


            /*
             * En este punto obtenemos cliente,
             * almacén, vendedor y productos.
             */

            $primera = $reservas->first();


            $cotiza = Cotiza::create([
                'codigo' => $this->siguienteCodigo(),
                'id_cliente' => $pedido->cliente_id,
                'id_usuario' => auth()->id(),
                'productos' => json_encode([]),
                'impuesto' => 0,
                'neto' => $pedido->total,
                'total' => $pedido->total,
                'metodo_pago' => null,
                'fecha' => now()->toDateString(),
                'id_local' => $primera->local_id,
                'id_almacen' => $primera->almacen->vargas_id,
                'valido' => 1,
                'estado' => 1,
                'cargo' => 0,
                'desc_porc' => 0,
            ]);


            $productos = [];


            foreach ($reservas as $reserva) {

                $producto = $reserva->producto;

                $detalle = $pedido->detalles
                    ->firstWhere(
                        'producto_id',
                        $reserva->producto_id
                    );


                $precio = $detalle->precio ?? 0;

                $importe =
                    $reserva->cantidad * $precio;


                DlleCotiza::create([
                    'id_cotiza' => $cotiza->id,
                    'id_dlle' => $detalle->id ?? 0,

                    'id_producto' =>
                        $producto->codigo,

                    'descripcion' =>
                        $producto->descripcion,

                    'cantidad' =>
                        $reserva->cantidad,

                    'saldo_inv' => 0,

                    'pre_uni' => $precio,

                    'descuento' => 0,

                    'importe' => $importe,

                    'total' => $importe,

                    'desc_total' => 0,

                    'estado' => 1,
                ]);


                $productos[] = [
                    'id' => $producto->id,
                    'codigo' => $producto->codigo,
                    'descripcion' => $producto->descripcion,
                    'cantidad' => $reserva->cantidad,
                    'precio' => $precio,
                    'total' => $importe,
                ];
            }


            $cotiza->update([
                'productos' =>
                    json_encode($productos)
            ]);


            /*
             * Marcar reservas como generadas.
             */

            foreach ($reservas as $reserva) {

                $reserva->update([
                    'generado' => true,
                ]);
            }


            return response()->json([
                'ok' => true,
                'mensaje' =>
                    'Cotización generada correctamente.',
                'cotiza_id' => $cotiza->id,
                'codigo' => $cotiza->codigo,
            ]);
        });
    }


    private function siguienteCodigo(): int
    {
        $ultimo = Cotiza::query()
            ->orderByDesc('codigo')
            ->value('codigo');

        return ((int) $ultimo) + 1;
    }
}