<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Apartado extends Model
{
    protected $table = 'apartados';

    protected $primaryKey = 'id_apartado';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'catalogo_id', 'cantidad',
        'fecha_apartado', 'fecha_limite', 'observaciones', 'estado',
        'payment_method', 'payment_status', 'paid_at',
        'bank_reference', 'transaction_confirmation',
    ];

    protected $casts = [
        'fecha_apartado' => 'datetime',
        'fecha_limite' => 'datetime',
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
