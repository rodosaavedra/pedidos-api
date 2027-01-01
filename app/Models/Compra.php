<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Compra extends Model
{
    protected $table = 'compras';
    public $timestamps = false;
    protected $fillable = ['codigo','id_proveedor','id_usuario','productos','impuesto','neto','total','metodo_pago','fecha','id_local','id_almacen','pagado','estado','glosa','descuento','desc_porc','anticipo','saldo','fecharemi','notaremi','contacto'];
    protected $casts = ['fecha'=>'date','fecharemi'=>'date','impuesto'=>'float','neto'=>'float','total'=>'float','descuento'=>'float','desc_porc'=>'float','anticipo'=>'float','saldo'=>'float','pagado'=>'boolean','estado'=>'boolean'];
    public function detalles(): HasMany { return $this->hasMany(DlleCompra::class, 'id_compra'); }
    public function proveedor(): BelongsTo { return $this->belongsTo(Proveedor::class, 'id_proveedor'); }
    public function almacen(): BelongsTo { return $this->belongsTo(Almacen::class, 'id_almacen'); }
}
