<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Servicio extends Model
{
    protected $table = 'servicios';

    protected $primaryKey = 'id_servicio';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'descripcion',
        'tipo',
        'costo',
        'estado',
        'imagen_principal',
        'galeria',
        'especificaciones',
    ];

    protected $casts = [
        'costo' => 'decimal:2',
        'estado' => 'boolean',
        'galeria' => 'array',
        'especificaciones' => 'array',
    ];

    public function carritoDetalles()
    {
        return $this->hasMany(
            CarritoDetalle::class,
            'id_servicio',
            'id_servicio'
        );
    }

    public function listaDeseos()
    {
        return $this->hasMany(
            ListaDeseo::class,
            'id_servicio',
            'id_servicio'
        );
    }

    public function solicitudDetalles()
    {
        return $this->hasMany(
            SolicitudDetalle::class,
            'id_servicio',
            'id_servicio'
        );
    }

    public function pedidoDetalles()
    {
        return $this->hasMany(PedidoDetalle::class, 'catalogo_id', 'id_servicio');
    }

    public function apartados()
    {
        return $this->hasMany(Apartado::class, 'catalogo_id', 'id_servicio');
    }

    public function reservaciones()
    {
        return $this->hasMany(Reservacion::class, 'catalogo_id', 'id_servicio');
    }

    public function favoritos()
    {
        return $this->hasMany(Favorito::class, 'catalogo_id', 'id_servicio');
    }
}
