<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KardexCab extends Model
{
    use HasFactory;

    protected $table = 'cab_kardex';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'id_respon',
        'id_almacen',
        'nrotrans_ini',
        'productos',
        'fecha',
        'tipo_trans',
        'motivo',
        'glosa',
        'estado',
    ];

    protected $casts = [
        'id' => 'integer',
        'codigo' => 'integer',
        'id_respon' => 'integer',
        'id_almacen' => 'integer',
        'nrotrans_ini' => 'integer',
        'fecha' => 'date',
        'estado' => 'integer',
    ];

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(
            Almacen::class,
            'id_almacen',
            'id'
        );
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'id_respon',
            'id'
        );
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(
            DetalleKardex::class,
            'id_kardex_cab',
            'id'
        );
    }
}
