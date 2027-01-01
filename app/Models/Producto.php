<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $table = 'productos';
    public $timestamps = false;
    protected $fillable = ['id_categoria','codigo','descripcion','imagen','stock','precio_compra','precio_venta','precio_comprasus','precio_ventasus','ventas','fecha','compras','id_proveedor','id_marca','estado','marca','industria','fmsi','lista1','lista2','lista3','diamexterno','diamcubo','nrodiente','nvocodigo','kind'];
    protected $casts = ['stock'=>'integer','precio_compra'=>'float','precio_venta'=>'float','precio_comprasus'=>'float','precio_ventasus'=>'float','ventas'=>'integer','compras'=>'integer','estado'=>'boolean','lista1'=>'float','lista2'=>'float','lista3'=>'float'];
    public function categoria(): BelongsTo { return $this->belongsTo(Categoria::class, 'id_categoria'); }
    public function marcaRelacion(): BelongsTo { return $this->belongsTo(Marca::class, 'id_marca'); }
    public function proveedor(): BelongsTo { return $this->belongsTo(Proveedor::class, 'id_proveedor'); }
    public function inventarios(): HasMany { return $this->hasMany(Inventario::class, 'id_producto'); }
    public function detallesPedido(): HasMany { return $this->hasMany(DetallePedido::class, 'producto_id'); }
    public function detallesKardex(): HasMany { return $this->hasMany(DetalleKardex::class, 'id_producto'); }
}
