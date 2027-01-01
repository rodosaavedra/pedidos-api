<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Local extends Model
{
    protected $table = 'local';
    public $timestamps = false;
    protected $fillable = ['nombre','direccion','estado'];
    protected $casts = ['estado'=>'boolean'];
    public function almacenes(): HasMany { return $this->hasMany(Almacen::class, 'id_local'); }
    public function inventarios(): HasMany { return $this->hasMany(Inventario::class, 'id_local'); }
}
