<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosSyncLog extends Model
{
    protected $table = 'pos_sync_logs';

    protected $fillable = [
        'tipo',
        'fecha_inicio',
        'fecha_fin',
        'creados',
        'actualizados',
        'omitidos',
        'errores',
        'mensaje',
    ];

    protected $casts = [
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
    ];
}