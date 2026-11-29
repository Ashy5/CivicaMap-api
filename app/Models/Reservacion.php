<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reservacion extends Model
{
    protected $table = 'reservaciones';

    protected $primaryKey = 'id_reservacion';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'catalogo_id', 'fecha', 'hora', 'estado',
        'observaciones', 'payment_method', 'payment_status', 'paid_at',
        'bank_reference', 'transaction_confirmation',
    ];

    protected $casts = [
        'fecha' => 'date',
        'hora' => 'string',
        'paid_at' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id', 'id_usuario');
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class, 'catalogo_id', 'id_servicio');
    }

    public function scopeDelUsuario($query, $idUsuario)
    {
        return $query->where('user_id', $idUsuario);
    }
}
