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
            // Pendiente: coordenadas exactas de la planta. Por ahora, centro de Ayotlán (Google Maps)
            'latitud' => 20.5299754,
            'longitud' => -102.3306392,
            'radio_entrega_km' => 3,
        ]);
    }
}
