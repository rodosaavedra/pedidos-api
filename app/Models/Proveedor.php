<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Proveedor extends Model
{
    use HasFactory;

    protected $table = 'proveedores';

    protected $fillable = [
        'Pos_id',
        'nombre',
        'contacto',
        'telefono',
        'email',
        'direccion',
        'activo',        
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function marcas(): HasMany
    {
        return $this->hasMany(Marca::class);
    }
}