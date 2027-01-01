<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'usuarios';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'usuario',
        'password',
        'perfil',
        'foto',
        'estado',
        'ultimo_login',
        'fecha',
        'stock_id',
        'id_local',
        'email',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'ultimo_login' => 'datetime',
            'fecha' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }
}
