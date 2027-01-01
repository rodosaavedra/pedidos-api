<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetallePedido extends Model
{
    protected $table = 'detalle_pedidos';
    protected $fillable = ['pedido_id','producto_id','codigo_producto','descripcion_producto','cantidad','precio_unitario','subtotal'];
    protected $casts = ['cantidad'=>'integer','precio_unitario'=>'float','subtotal'=>'float'];
    public function pedido(): BelongsTo { return $this->belongsTo(Pedido::class, 'pedido_id'); }
    public function producto(): BelongsTo { return $this->belongsTo(Producto::class, 'producto_id'); }
}
