<?php

namespace Database\Seeders;

use App\Models\CategoriaReporte;
use Illuminate\Database\Seeder;

class CategoriaReporteSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Baches', 'Alumbrado público', 'Fugas de agua', 'Pelea vecinal', 'Jardinería'] as $nombre) {
            CategoriaReporte::firstOrCreate(
                ['nombre' => $nombre],
                ['descripcion' => "Reportes de {$nombre}", 'estado' => true]
            );
        }
    }
}
