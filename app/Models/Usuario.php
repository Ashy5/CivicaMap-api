<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'usuarios';

    protected $primaryKey = 'id_usuario';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'correo',
        'password',
        'fecha_registro',
        'estado',
        'google_id',
        'avatar_url',
        'avatar_public_id',
    ];

    // Nunca se devuelve la contraseña en las respuestas JSON
    protected $hidden = [
        'password',
        'google_id',
        'avatar_public_id',
    ];

    protected $casts = [
        'fecha_registro' => 'datetime',
        'estado' => 'boolean',
        'password' => 'hashed',
    ];

    public function esCliente(): bool
    {
        return $this->roles()->where('nombre', 'Cliente')->exists();
    }

    public function esAdministrador(): bool
    {
        return $this->roles()->where('nombre', Rol::ADMINISTRADOR)->exists();
    }

    public function rolesPersonal()
    {
        return $this->roles()
            ->whereNotIn('roles.nombre', [Rol::ADMINISTRADOR, Rol::CLIENTE])
            ->whereHas('categorias');
    }

    public function roles()
    {
        return $this->belongsToMany(
            Rol::class,
            'usuario_rol',
            'id_usuario',
            'id_rol'
        );
    }

    public function autenticaciones()
    {
        return $this->hasMany(
            Autenticacion::class,
            'id_usuario',
            'id_usuario'
        );
    }

    public function reportes()
    {
        return $this->hasMany(
            Reporte::class,
            'id_usuario',
            'id_usuario'
        );
    }

    public function listaDeseos()
    {
        return $this->hasMany(
            ListaDeseo::class,
            'id_usuario',
            'id_usuario'
        );
    }

    public function carritos()
    {
        return $this->hasMany(
            Carrito::class,
            'id_usuario',
            'id_usuario'
        );
    }

    public function solicitudes()
    {
        return $this->hasMany(
            Solicitud::class,
            'id_usuario',
            'id_usuario'
        );
    }

    public function pedidos()
    {
        return $this->hasMany(Pedido::class, 'user_id', 'id_usuario');
    }

    public function apartados()
    {
        return $this->hasMany(Apartado::class, 'user_id', 'id_usuario');
    }

    public function reservaciones()
    {
        return $this->hasMany(Reservacion::class, 'user_id', 'id_usuario');
    }

    public function favoritos()
    {
        return $this->hasMany(Favorito::class, 'user_id', 'id_usuario');
    }

    public function logs()
    {
        return $this->hasMany(
            Log::class,
            'id_usuario',
            'id_usuario'
        );
    }
}
