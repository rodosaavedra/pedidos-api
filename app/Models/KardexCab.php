<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KardexCab extends Model
{
    protected $table = 'cab_kardex';
    public $timestamps = false;
    protected $fillable = ['codigo','id_respon','id_almacen','nrotrans_ini','productos','fecha','tipo_trans','motivo','glosa','estado'];
    protected $casts = ['codigo'=>'integer','fecha'=>'date','estado'=>'boolean'];

    public function almacen(): BelongsTo { return $this->belongsTo(Almacen::class, 'id_almacen'); }
    public function responsable(): BelongsTo { return $this->belongsTo(User::class, 'id_respon', 'id'); }
    public function detalles(): HasMany { return $this->hasMany(DetalleKardex::class, 'id_kardex', 'codigo'); }
}
