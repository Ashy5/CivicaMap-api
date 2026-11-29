<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Favorito extends Model
{
    protected $table = 'favoritos';

    protected $primaryKey = 'id_favorito';

    protected $fillable = ['user_id', 'catalogo_id'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id', 'id_usuario');
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class, 'catalogo_id', 'id_servicio');
    }
}
