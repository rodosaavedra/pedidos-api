<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Compra extends Model
{
    use HasFactory;

    protected $table = 'compras';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'id_proveedor',
        'id_usuario',
        'productos',
        'impuesto',
        'neto',
        'total',
        'metodo_pago',
        'fecha',
        'id_local',
        'id_almacen',
        'pagado',
        'estado',
        'glosa',
        'descuento',
        'desc_porc',
        'anticipo',
        'saldo',
        'fecharemi',
        'notaremi',
        'contacto',
    ];

    protected $casts = [
        'fecha' => 'date',
        'fecharemi' => 'datetime',
        'impuesto' => 'decimal:2',
        'neto' => 'decimal:2',
        'total' => 'decimal:2',
        'descuento' => 'decimal:2',
        'anticipo' => 'decimal:2',
        'saldo' => 'decimal:2',
        'pagado' => 'boolean',
        'estado' => 'boolean',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(DlleCompra::class, 'id_compra');
    }
}