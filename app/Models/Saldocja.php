<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Saldocja extends Model
{
    protected $table = '_saldocja';

    public $timestamps = false;

    protected $fillable = [
        'id_local',
        'id_cajero',
        'descripcion',
        'fecha',
        'ingreso',
        'egreso',
        'saldo',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'ingreso' => 'float',
        'egreso' => 'float',
        'saldo' => 'float',
    ];
}