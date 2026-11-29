<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    public const ESTADO_PENDIENTE = 'Pendiente';

    public const ESTADO_PROCESANDO = 'Procesando';

    public const ESTADO_APROBADO = 'Aprobado';

    public const ESTADO_RECHAZADO = 'Rechazado';

    public const ESTADO_CANCELADO = 'Cancelado';

    public const ESTADO_REEMBOLSADO = 'Reembolsado';

    protected $table = 'pagos';

    protected $fillable = [
        'numero_transaccion',
        'pedido_id',
        'user_id',
        'pasarela',
        'metodo_pago',
        'monto',
        'estado',
        'mensaje_pasarela',
        'referencia_externa',
        'pagado_en',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'pagado_en' => 'datetime',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class, 'pedido_id', 'id_pedido');
    }

    public function user()
    {
        return $this->belongsTo(Usuario::class, 'user_id', 'id_usuario');
    }
}
