<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendedor extends Model
{
    protected $table = 'vendedores';
    public $timestamps = false;
    protected $fillable = ['nombre','direccion','telefono'];
    public function pedidos(): HasMany { return $this->hasMany(Pedido::class, 'vendedor_id'); }
    public function ventas(): HasMany { return $this->hasMany(Venta::class, 'id_vendedor'); }
}
