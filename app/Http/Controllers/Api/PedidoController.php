<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePedidoRequest;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PedidoController extends Controller
{
    public function store(StorePedidoRequest $request): PedidoResource
    {
        $data = $request->validated();
        $pedido = DB::transaction(function () use ($data) {
            $ids = collect($data['productos'])->pluck('producto_id')->unique();
            $productos = DB::table('productos')->whereIn('id', $ids)->get()->keyBy('id');
            $total = 0;
            $detalles = [];
            foreach ($data['productos'] as $item) {
                $producto = $productos->get($item['producto_id']);
                if (!$producto || (int) $producto->estado !== 1) throw ValidationException::withMessages(['productos' => ["El producto {$item['producto_id']} no está disponible."]]);
                $cantidad = (int) $item['cantidad'];
                if ($cantidad < 1) throw ValidationException::withMessages(['productos' => ['La cantidad debe ser mayor a cero.']]);
                $precio = (float) $producto->precio_venta;
                $subtotal = $precio * $cantidad;
                $total += $subtotal;
                $detalles[] = ['producto_id' => $producto->id, 'codigo_producto' => $producto->codigo, 'descripcion_producto' => $producto->descripcion, 'cantidad' => $cantidad, 'precio_unitario' => $precio, 'subtotal' => $subtotal];
            }
            $pedido = Pedido::create(['nombre_cliente' => $data['nombre_cliente'], 'celular_whatsapp' => $data['celular_whatsapp'], 'direccion_entrega' => $data['direccion_entrega'], 'observaciones' => $data['observaciones'] ?? null, 'estado' => 'pendiente', 'total' => $total, 'fecha_pedido' => now()]);
            $pedido->detalles()->createMany($detalles);
            return $pedido;
        });
        return new PedidoResource($pedido->load('detalles'));
    }

    public function show(Pedido $pedido): PedidoResource
    {
        return new PedidoResource($pedido->load('detalles'));
    }
}
