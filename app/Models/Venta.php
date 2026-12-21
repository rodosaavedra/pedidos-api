<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Model
{
    use HasFactory;

    protected $table = 'ventas';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'id_cliente',
        'id_vendedor',
        'productos',
        'impuesto',
        'neto',
        'total',
        'metodo_pago',
        'fecha',
        'id_local',
        'id_almacen',
        'anticipo',
        'saldo',
        'pagado',
        'estado',
        'glosa',
        'descuento',
        'desc_porc',
        'lista',
        'dif',
        'entregado',
    ];

    protected $casts = [
        'fecha' => 'date',
        'impuesto' => 'decimal:2',
        'neto' => 'decimal:2',
        'total' => 'decimal:2',
        'anticipo' => 'decimal:2',
        'saldo' => 'decimal:2',
        'descuento' => 'decimal:2',
        'desc_porc' => 'float',
        'pagado' => 'boolean',
        'estado' => 'boolean',
        'dif' => 'boolean',
        'entregado' => 'boolean',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(DlleVenta::class, 'id_venta');
    }
}