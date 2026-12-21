<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegTrans extends Model
{
    protected $table = 'reg_trans';

    public $timestamps = false;

    protected $fillable = [
        'cod_trans',
        'movto',
        'fecha',
        'tipo_ope',
        'fecha_ope',
        'hora_ope',
        'id_usuario',
        'usuario',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'fecha_ope' => 'datetime',
        'hora_ope' => 'datetime',
    ];
}