<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Services\ReporteVentas;
use Illuminate\View\View;

/**
 * Inicio del panel: ventas de hoy, de la semana y del mes, más lo que falta por atender.
 */
class InicioAdminController extends Controller
{
    public function __invoke(): View
    {
        $hoy = today();

        return view('admin.inicio', [
            'reportes' => [
                'Hoy' => ReporteVentas::del('dia', $hoy),
                'Esta semana' => ReporteVentas::del('semana', $hoy),
                'Este mes' => ReporteVentas::del('mes', $hoy),
            ],
            // Scope del modelo: pendiente, preparando o en camino
            'porAtender' => Pedido::pendientes()->count(),
        ]);
    }
}
