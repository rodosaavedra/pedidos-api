<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    protected $table = 'clientes';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'documento',
        'email',
        'telefono',
        'direccion',
        'fecha_nacimiento',
        'compras',
        'ultima_compra',
        'deuda',
        'ultimo_pago',
        'limite_deuda',
        'estado',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'ultima_compra' => 'datetime',
        'ultimo_pago' => 'datetime',
        'fecha' => 'datetime',
        'compras' => 'integer',
        'deuda' => 'float',
        'limite_deuda' => 'float',
        'estado' => 'boolean',
    ];
}