<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetalleKardex extends Model
{
    protected $table = 'kardex';
    public $timestamps = false;
    protected $fillable = ['id_kardex','id_almacen','id_producto','cod_producto','descripcion','codigo','fecha','movto','ingreso','egreso','saldo','estado'];
    protected $casts = ['fecha'=>'date','ingreso'=>'integer','egreso'=>'integer','saldo'=>'integer','estado'=>'boolean'];
    public function cabecera(): BelongsTo { return $this->belongsTo(KardexCab::class, 'id_kardex', 'codigo'); }
    public function producto(): BelongsTo { return $this->belongsTo(Producto::class, 'id_producto'); }
    public function almacen(): BelongsTo { return $this->belongsTo(Almacen::class, 'id_almacen'); }
}
