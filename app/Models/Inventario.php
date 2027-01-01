<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inventario extends Model
{
    protected $table = 'inventario';
    public $timestamps = false;
    protected $fillable = ['id_local','id_almacen','id_producto','cod_producto','descripcion','stock','estado','ventas','compras','fecha'];
    protected $casts = ['stock'=>'integer','estado'=>'boolean','ventas'=>'integer','compras'=>'integer','fecha'=>'datetime'];
    public function producto(): BelongsTo { return $this->belongsTo(Producto::class, 'id_producto'); }
    public function almacen(): BelongsTo { return $this->belongsTo(Almacen::class, 'id_almacen'); }
    public function local(): BelongsTo { return $this->belongsTo(Local::class, 'id_local'); }
}
