<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pedido extends Model
{
    protected $table = 'pedidos';
    protected $fillable = ['almacen_id','vendedor_id','nombre_cliente','celular_whatsapp','direccion_entrega','estado','total','forma_pago','vendido_at','observaciones','fecha_pedido'];
    protected $casts = ['total'=>'float','vendido_at'=>'datetime','fecha_pedido'=>'datetime'];
    public function detalles(): HasMany { return $this->hasMany(DetallePedido::class, 'pedido_id'); }
    public function reservas(): HasMany { return $this->hasMany(PedidoReserva::class, 'pedido_id'); }
    public function almacen(): BelongsTo { return $this->belongsTo(Almacen::class, 'almacen_id'); }
    public function vendedor(): BelongsTo { return $this->belongsTo(Vendedor::class, 'vendedor_id'); }
}
