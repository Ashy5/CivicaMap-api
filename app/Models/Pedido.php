<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pedido extends Model
{
    public const ESTADO_PENDIENTE_PAGO = 'PENDIENTE_PAGO';

    public const ESTADO_PENDIENTE = self::ESTADO_PENDIENTE_PAGO;

    public const ESTADO_PAGADO = 'PAGADO';

    public const ESTADO_EN_PREPARACION = 'En preparación';

    public const ESTADO_ENVIADO = 'Enviado';

    public const ESTADO_FINALIZADO = 'Finalizado';

    public const ESTADO_CANCELADO = 'CANCELADO';

    public const PAGO_PENDIENTE = 'Pendiente';

    public const PAGO_PROCESANDO = 'Procesando';

    public const PAGO_APROBADO = 'Aprobado';

    public const PAGO_RECHAZADO = 'Rechazado';

    public const PAGO_CANCELADO = 'Cancelado';

    public const PAGO_REEMBOLSADO = 'Reembolsado';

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

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'pedido_id', 'id_pedido');
    }

    public function scopeDelUsuario($query, $idUsuario)
    {
        return $query->where('user_id', $idUsuario);
    }
}
