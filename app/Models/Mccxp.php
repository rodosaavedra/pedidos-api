<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mccxp extends Model
{
    protected $table = 'mccxp';

    protected $primaryKey = 'mccxpid';

    public $timestamps = false;

    protected $fillable = [
        'mccxpid_compra',
        'mccxpid_prove',
        'mccxpid_local',
        'mccxpid_cob',
        'mccxpfecha',
        'mccxpimporte',
        'mccxpa_cuenta',
        'mccxpsaldo',
        'mccxpfepago',
        'mccxpglosa',
        'mccxppagado',
        'mccxpestado',
        'mccxpcontacto',
    ];

    protected $casts = [
        'mccxpfecha' => 'date',
        'mccxpfepago' => 'datetime',
        'mccxpimporte' => 'float',
        'mccxpa_cuenta' => 'float',
        'mccxpsaldo' => 'float',
        'mccxppagado' => 'boolean',
        'mccxpestado' => 'boolean',
    ];
}