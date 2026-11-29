<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pedido extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';

    protected $table = 'pedidos';

    protected $primaryKey = 'id_pedido';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'fecha', 'estado', 'total', 'observaciones',
        'payment_method', 'payment_status', 'paid_at',
        'bank_reference', 'transaction_confirmation',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'total' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id', 'id_usuario');
    }

    public function pedidoDetalles()
    {
        return $this->hasMany(PedidoDetalle::class, 'pedido_id', 'id_pedido');
    }

    public function scopeDelUsuario($query, $idUsuario)
    {
        return $query->where('user_id', $idUsuario);
    }
}
