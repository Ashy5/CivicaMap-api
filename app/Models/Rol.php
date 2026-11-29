<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rol extends Model
{
    public const ADMINISTRADOR = 'Administrador';

    public const CLIENTE = 'Cliente';

    protected $table = 'roles';

    protected $primaryKey = 'id_rol';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'descripcion',
    ];

    public function usuarios()
    {
        return $this->belongsToMany(
            Usuario::class,
            'usuario_rol',
            'id_rol',
            'id_usuario'
        );
    }

    public function categorias()
    {
        return $this->belongsToMany(
            CategoriaReporte::class,
            'rol_categoria',
            'id_rol',
            'id_categoria'
        );
    }
}
