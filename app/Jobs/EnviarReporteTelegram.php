<?php

namespace App\Jobs;

use App\Services\ReporteVentas;
use App\Services\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Manda al chat de Telegram el reporte de ventas en PDF con un resumen en el texto.
 * Lo despachan el comando ventas:resumen-diario (todos los días a las 22:00) y el botón
 * "Enviar a Telegram" de la página de reportes del panel.
 *
 * En la cola solo se guardan el periodo y la fecha: el reporte se arma al enviarse,
 * así trae los pedidos tal como están en ese momento.
 */
class EnviarReporteTelegram implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public $backoff = [10, 30];

    public function __construct(public string $periodo, public CarbonImmutable $fecha)
    {
        //
    }

    public function handle(Telegram $telegram): void
    {
        if (! $telegram->configurado()) {
            return;
        }

        $reporte = ReporteVentas::del($this->periodo, $this->fecha);

        $telegram->enviarDocumento($reporte->pdf()->output(), $reporte->nombreArchivo(), $this->resumen($reporte));
    }

    /**
     * Texto debajo del PDF (máximo 1024 caracteres): solo las cifras principales.
     */
    public function resumen(ReporteVentas $reporte): string
    {
        $periodo = ReporteVentas::PERIODOS[$reporte->periodo];
        $pedidos = $reporte->vendidos()->count();

        $lineas = [
            '📊 <b>Reporte de ventas</b>',
            $periodo.': '.$reporte->titulo(),
            '',
        ];

        if ($pedidos === 0) {
            $lineas[] = 'No hubo pedidos en este periodo.';
        } else {
            $lineas[] = '💵 Total vendido: <b>$'.number_format($reporte->totalVendido(), 2).'</b>';
            $lineas[] = '🧾 Pedidos: '.$pedidos.' ('.$reporte->aDomicilio().' a domicilio)';
            $lineas[] = '🚚 De eso, flete: $'.number_format($reporte->totalFlete(), 2);
        }

        if ($reporte->cancelados() > 0) {
            $lineas[] = '❌ Cancelados: '.$reporte->cancelados().' (no suman)';
        }

        return implode("\n", $lineas);
    }
}
