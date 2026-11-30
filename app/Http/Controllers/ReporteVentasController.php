<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteVentasRequest;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Reportes de ventas del panel: se ven en pantalla y se descargan en PDF.
 * Los cálculos los hace App\Services\ReporteVentas (los mismos que el inicio del panel y el correo diario).
 */
class ReporteVentasController extends Controller
{
    public function index(ReporteVentasRequest $request): View
    {
        return view('admin.reportes.index', [
            'reporte' => $request->reporte(),
            // La fecha elegida (para la semana, $reporte->desde es el lunes, no este día)
            'fecha' => $request->validated('fecha'),
        ]);
    }

    public function descargar(ReporteVentasRequest $request): Response
    {
        $reporte = $request->reporte();

        return $reporte->pdf()->download($reporte->nombreArchivo());
    }
}
