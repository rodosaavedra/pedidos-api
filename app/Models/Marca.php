<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Marca extends Model
{
    protected $table = 'marcas';
    protected $fillable = ['nombre','imagen','proveedor_id','activo'];
    protected $casts = ['activo'=>'boolean'];
    public function proveedor(): BelongsTo { return $this->belongsTo(Proveedor::class, 'proveedor_id'); }
    public function productos(): HasMany { return $this->hasMany(Producto::class, 'id_marca'); }
}
