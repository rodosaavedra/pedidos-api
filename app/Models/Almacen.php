<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Almacen extends Model
{
    protected $table = 'almacenes';
    public $timestamps = false;
    protected $fillable = ['nombre', 'id_local', 'estado'];
    protected $casts = ['estado' => 'boolean'];

    public function local(): BelongsTo { return $this->belongsTo(Local::class, 'id_local'); }
    public function inventarios(): HasMany { return $this->hasMany(Inventario::class, 'id_almacen'); }
    public function pedidos(): HasMany { return $this->hasMany(Pedido::class, 'almacen_id'); }
    public function ventas(): HasMany { return $this->hasMany(Venta::class, 'id_almacen'); }
    public function compras(): HasMany { return $this->hasMany(Compra::class, 'id_almacen'); }
    public function kardex(): HasMany { return $this->hasMany(KardexCab::class, 'id_almacen'); }
}
