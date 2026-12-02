<?php

namespace App\Services;

use App\Models\Pedido;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Ventas de un periodo (día, semana o mes): pedidos, total vendido, flete y material vendido.
 * Lo usan el inicio del panel y el correo del resumen diario, así los números siempre coinciden.
 *
 * Regla de negocio: venta = todo pedido que no esté cancelado (aunque no se haya entregado todavía).
 * Los cancelados no suman: solo se cuentan aparte.
 *
 * Uso: ReporteVentas::del('semana', today())->totalVendido()
 */
class ReporteVentas
{
    // Clave (la que viaja en la URL) => texto que ve el admin
    public const PERIODOS = ['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes'];

    /**
     * @param  Collection<int, Pedido>  $pedidos  todos los pedidos del periodo, con 'productos' cargado
     */
    public function __construct(
        public readonly string $periodo,
        public readonly CarbonImmutable $desde,
        public readonly CarbonImmutable $hasta,
        public readonly Collection $pedidos,
    ) {}

    /**
     * Busca los pedidos del día, la semana (lunes a domingo) o el mes que contiene a $fecha.
     */
    public static function del(string $periodo, CarbonImmutable $fecha): self
    {
        [$desde, $hasta] = self::rango($periodo, $fecha);

        // Eager loading: productos (material vendido) y sucursal + detalles_count (tabla admin.pedidos._tabla)
        $pedidos = Pedido::whereBetween('created_at', [$desde, $hasta])
            ->with(['productos', 'sucursal'])
            ->withCount('detalles')
            ->oldest('id')
            ->get();

        return new self($periodo, $desde, $hasta, $pedidos);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function rango(string $periodo, CarbonImmutable $fecha): array
    {
        return match ($periodo) {
            'dia' => [$fecha->startOfDay(), $fecha->endOfDay()],
            'semana' => [$fecha->startOfWeek(CarbonImmutable::MONDAY), $fecha->endOfWeek(CarbonImmutable::SUNDAY)],
            'mes' => [$fecha->startOfMonth(), $fecha->endOfMonth()],
            default => throw new InvalidArgumentException("Periodo no válido: {$periodo}"),
        };
    }

    /**
     * Texto del periodo: "lunes 30 de noviembre de 2026", "del 30/11 al 06/12/2026" o "noviembre de 2026".
     */
    public function titulo(): string
    {
        return match ($this->periodo) {
            'dia' => $this->desde->translatedFormat('l j \d\e F \d\e Y'),
            'semana' => 'del '.$this->desde->format('d/m').' al '.$this->hasta->format('d/m/Y'),
            'mes' => $this->desde->translatedFormat('F \d\e Y'),
        };
    }

    /** @return Collection<int, Pedido> */
    public function vendidos(): Collection
    {
        return $this->pedidos->where('estado', '!=', 'cancelado')->values();
    }

    public function cancelados(): int
    {
        return $this->pedidos->where('estado', 'cancelado')->count();
    }

    public function totalVendido(): float
    {
        return (float) $this->vendidos()->sum('total');
    }

    public function totalFlete(): float
    {
        return (float) $this->vendidos()->sum('costo_envio');
    }

    public function aDomicilio(): int
    {
        return $this->vendidos()->where('tipo_entrega', 'domicilio')->count();
    }

    /**
     * Ventas de cada día del periodo (para la semana y el mes), incluidos los días sin ventas.
     * Si el periodo es el actual, termina hoy: los días que no han pasado no se listan.
     *
     * @return \Illuminate\Support\Collection<string, array{fecha: CarbonImmutable, pedidos: int, total: float}>
     */
    public function porDia(): \Illuminate\Support\Collection
    {
        $porFecha = $this->vendidos()->groupBy(fn (Pedido $pedido) => $pedido->created_at->format('Y-m-d'));
        $ultimoDia = $this->hasta->min(today())->startOfDay();

        return collect(CarbonPeriod::create($this->desde->startOfDay(), $ultimoDia))
            ->mapWithKeys(function ($dia) use ($porFecha) {
                $pedidos = $porFecha->get($dia->format('Y-m-d'), collect());

                return [$dia->format('Y-m-d') => [
                    'fecha' => CarbonImmutable::instance($dia),
                    'pedidos' => $pedidos->count(),
                    'total' => (float) $pedidos->sum('total'),
                ]];
            });
    }

    /**
     * El reporte en PDF (vista pdf.reporte-ventas). Lo descarga el panel y, más adelante, se manda a Telegram.
     */
    public function pdf(): DomPdf
    {
        // font_subsetting: incrusta solo las letras que se usan de DejaVu Sans (de ~860 KB a unos cuantos KB)
        return Pdf::loadView('pdf.reporte-ventas', ['reporte' => $this])
            ->setPaper('letter')
            ->setOption('enable_font_subsetting', true);
    }

    /**
     * reporte-ventas-dia-2026-11-30.pdf, reporte-ventas-semana-2026-11-30.pdf (lunes) o reporte-ventas-mes-2026-11.pdf
     */
    public function nombreArchivo(): string
    {
        $fecha = $this->periodo === 'mes' ? $this->desde->format('Y-m') : $this->desde->format('Y-m-d');

        return "reporte-ventas-{$this->periodo}-{$fecha}.pdf";
    }

    /**
     * Cada producto con la cantidad e importe vendidos, de mayor a menor importe.
     * Se arma con los datos guardados en el pedido (pivot), no con el precio actual del producto.
     *
     * @return \Illuminate\Support\Collection<int, array{nombre: string, unidad: string, cantidad: int, importe: float}>
     */
    public function productos(): \Illuminate\Support\Collection
    {
        return $this->vendidos()->flatMap->productos
            ->groupBy('id')
            ->map(fn ($renglones) => [
                'nombre' => $renglones->first()->nombre,
                'unidad' => $renglones->first()->unidad_texto,
                'cantidad' => (int) $renglones->sum('pivot.cantidad'),
                'importe' => (float) $renglones->sum('pivot.subtotal'),
            ])
            ->sortByDesc('importe')
            ->values();
    }
}
