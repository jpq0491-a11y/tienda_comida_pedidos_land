<?php

namespace Database\Seeders;

use App\Models\Sucursal;
use Illuminate\Database\Seeder;

class SucursalSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Planta de Construblock (datos de su página). El teléfono es el WhatsApp de ventas
        Sucursal::create([
            'nombre' => 'Planta Construblock',
            'direccion' => 'Carretera Santa Rita - La Ribera Km 3.5, Ayotlán, Jal. 47930',
            'telefono' => '3315206913',
            // Frente a la planta, sobre la carretera (enlace de Google Maps que pasó el negocio)
            'latitud' => 20.5006622,
            'longitud' => -102.3311952,
            'radio_entrega_km' => 30,
        ]);
    }
}
