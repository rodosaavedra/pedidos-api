<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mccxp extends Model
{
    protected $table = 'mccxp';
    protected $primaryKey = 'mccxpid';
    public $timestamps = false;
    protected $fillable = ['mccxpid_venta','mccxpid_clie','mccxpid_local','mccxpid_cob','mccxpfecha','mccxpimporte','mccxpa_cuenta','mccxpsaldo','mccxpfepago','mccxpglosa','mccxppagado','mccxpestado','mccxpcontacto'];
    protected $casts = ['mccxpfecha'=>'date','mccxpfepago'=>'date','mccxpimporte'=>'float','mccxpsaldo'=>'float','mccxppagado'=>'boolean','mccxpestado'=>'boolean'];
}
