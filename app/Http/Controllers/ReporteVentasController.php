<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteVentasRequest;
use App\Jobs\EnviarReporteTelegram;
use App\Services\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Throwable;

/**
 * Reportes de ventas del panel: se ven en pantalla, se descargan en PDF y se mandan a Telegram.
 * Los cálculos los hace App\Services\ReporteVentas (los mismos que el inicio del panel y el correo diario).
 */
class ReporteVentasController extends Controller
{
    public function index(ReporteVentasRequest $request, Telegram $telegram): View
    {
        return view('admin.reportes.index', [
            'reporte' => $request->reporte(),
            // La fecha elegida (para la semana, $reporte->desde es el lunes, no este día)
            'fecha' => $request->validated('fecha'),
            // El botón "Enviar a Telegram" solo aparece si el .env tiene el bot configurado
            'telegramConfigurado' => $telegram->configurado(),
        ]);
    }

    public function descargar(ReporteVentasRequest $request): Response
    {
        $reporte = $request->reporte();

        return $reporte->pdf()->download($reporte->nombreArchivo());
    }

    /**
     * Pone en la cola el envío del reporte (PDF + resumen) al chat de Telegram del negocio.
     */
    public function enviarTelegram(ReporteVentasRequest $request, Telegram $telegram): RedirectResponse
    {
        $datos = $request->validated();
        $regreso = redirect()->route('admin.reportes.index', $datos);

        if (! $telegram->configurado()) {
            return $regreso->with('error', 'Telegram no está configurado: falta TELEGRAM_BOT_TOKEN o TELEGRAM_CHAT_ID en el .env.');
        }

        try {
            EnviarReporteTelegram::dispatch($datos['periodo'], CarbonImmutable::parse($datos['fecha']));
        } catch (Throwable $error) {
            report($error);

            return $regreso->with('error', 'No se pudo enviar el reporte a Telegram. Inténtalo de nuevo.');
        }

        return $regreso->with('exito', 'El reporte se está enviando a Telegram. Llegará en unos segundos.');
    }
}
