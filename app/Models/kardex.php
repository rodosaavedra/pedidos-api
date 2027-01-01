<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetalleKardex extends Model
{
    use HasFactory;

    protected $table = 'kardex';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'id_kardex',
        'id_almacen',
        'id_producto',
        'cod_producto',
        'descripcion',
        'codigo',
        'fecha',
        'movto',
        'ingreso',
        'egreso',
        'saldo',
        'estado',
    ];

    protected $casts = [
        'id_kardex' => 'integer',
        'id_almacen' => 'integer',
        'id_producto' => 'integer',
        'codigo' => 'integer',
        'fecha' => 'date',
        'ingreso' => 'integer',
        'egreso' => 'integer',
        'saldo' => 'integer',
        'estado' => 'integer',
    ];

    public function kardexCab(): BelongsTo
    {
        return $this->belongsTo(
            KardexCab::class,
            'id_kardex',
            'codigo'
        );
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(
            Producto::class,
            'id_producto',
            'id'
        );
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(
            Almacen::class,
            'id_almacen',
            'id'
        );
    }
}