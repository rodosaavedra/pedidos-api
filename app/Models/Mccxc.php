<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mccxc extends Model
{
    protected $table = 'mccxc';

    protected $primaryKey = 'mccxcid';

    public $timestamps = false;

    protected $fillable = [
        'mccxcid_venta',
        'mccxcid_clie',
        'mccxcid_local',
        'mccxcid_cob',
        'mccxcfecha',
        'mccxcimporte',
        'mccxca_cuenta',
        'mccxcsaldo',
        'mccxcfepago',
        'mccxcglosa',
        'mccxcpagado',
        'mccxcestado',
    ];

    protected $casts = [
        'mccxcfecha' => 'date',
        'mccxcfepago' => 'datetime',
        'mccxcimporte' => 'float',
        'mccxca_cuenta' => 'float',
        'mccxcsaldo' => 'float',
        'mccxcpagado' => 'boolean',
        'mccxcestado' => 'boolean',
    ];
}