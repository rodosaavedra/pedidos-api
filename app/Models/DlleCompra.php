<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DlleCompra extends Model
{
    use HasFactory;

    protected $table = 'dllecompras';

    public $timestamps = false;

    protected $fillable = [
        'id_compra',
        'id_dlle',
        'id_producto',
        'descripcion',
        'cantidad',
        'saldo_inv',
        'pre_uni',
        'descuento',
        'importe',
        'total',
        'desc_total',
        'estado',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'saldo_inv' => 'integer',
        'pre_uni' => 'float',
        'descuento' => 'float',
        'importe' => 'float',
        'total' => 'float',
        'desc_total' => 'float',
        'estado' => 'boolean',
    ];

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class, 'id_compra');
    }
}