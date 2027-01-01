<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Proveedor extends Model
{
    protected $table = 'proveedores';
    public $timestamps = false;
    protected $fillable = ['nombre','documento','email','telefono','direccion','fecha_nacimiento','compras','ultima_compra','fecha','deuda','limite_deuda'];
    protected $casts = ['fecha_nacimiento'=>'date','ultima_compra'=>'datetime','fecha'=>'datetime','compras'=>'integer','deuda'=>'float','limite_deuda'=>'float'];
    public function marcas(): HasMany { return $this->hasMany(Marca::class, 'proveedor_id'); }
    public function compras(): HasMany { return $this->hasMany(Compra::class, 'id_proveedor'); }
}
