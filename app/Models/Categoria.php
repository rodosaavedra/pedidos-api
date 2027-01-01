<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends Model
{
    protected $table = 'categorias';
    public $timestamps = false;
    protected $fillable = ['categoria','fecha'];
    protected $casts = ['fecha'=>'datetime'];
    public function productos(): HasMany { return $this->hasMany(Producto::class, 'id_categoria'); }
}
