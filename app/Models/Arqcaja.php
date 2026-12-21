<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Arqcaja extends Model
{
    protected $table = '_arqcaja';

    public $timestamps = false;

    protected $fillable = [
        'id_local',
        'id_cajero',
        'cliente',
        'id_transa',
        'movto',
        'glosa',
        'doc_e',
        'fecha',
        'ingreso',
        'egreso',
        'saldo',
        'moneda',
        'estado',
    ];

    protected $casts = [
        'fecha' => 'date',
        'ingreso' => 'float',
        'egreso' => 'float',
        'saldo' => 'float',
        'doc_e' => 'boolean',
        'estado' => 'boolean',
    ];
}