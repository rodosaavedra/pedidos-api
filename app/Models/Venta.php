<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Venta extends Model
{
    protected $table = 'ventas';
    public $timestamps = false;
    protected $fillable = ['codigo','id_cliente','id_vendedor','productos','impuesto','neto','total','metodo_pago','fecha','id_local','id_almacen','anticipo','saldo','pagado','estado','glosa','descuento','desc_porc','lista','dif','entregado','cotiza','estado_pago'];
    protected $casts = ['fecha'=>'date','impuesto'=>'float','neto'=>'float','total'=>'float','anticipo'=>'float','saldo'=>'float','descuento'=>'float','desc_porc'=>'float','pagado'=>'boolean','estado'=>'boolean','dif'=>'boolean','entregado'=>'boolean'];
    public function detalles(): HasMany { return $this->hasMany(DlleVenta::class, 'id_venta'); }
    public function cliente(): BelongsTo { return $this->belongsTo(Cliente::class, 'id_cliente'); }
    public function vendedor(): BelongsTo { return $this->belongsTo(Vendedor::class, 'id_vendedor'); }
}
