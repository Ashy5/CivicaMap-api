<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedidoDetalle extends Model
{
    protected $table = 'pedido_detalles';

    protected $primaryKey = 'id_detalle';

    public $timestamps = false;

    protected $fillable = [
        'pedido_id', 'catalogo_id', 'nombre_producto', 'cantidad', 'precio', 'importe',
    ];

    protected $casts = [
        'precio' => 'decimal:2',
        'importe' => 'decimal:2',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class, 'pedido_id', 'id_pedido');
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class, 'catalogo_id', 'id_servicio');
    }
}
