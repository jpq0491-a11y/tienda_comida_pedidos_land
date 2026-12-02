<?php

namespace App\Http\Requests;

use App\Services\ReporteVentas;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Periodo y fecha del reporte de ventas (llegan por la URL: ?periodo=semana&fecha=2026-11-30).
 * El permiso ya lo revisa el Gate 'administrar' en el grupo de rutas del panel.
 */
class ReporteVentasRequest extends FormRequest
{
    /**
     * Si los datos no son válidos se regresa a la página de reportes sin parámetros (hoy).
     * Sin esto se regresaría a la misma URL inválida y se haría un ciclo de redirecciones.
     */
    protected $redirectRoute = 'admin.reportes.index';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Sin parámetros, el reporte es del día de hoy.
     */
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing([
            'periodo' => 'dia',
            'fecha' => today()->format('Y-m-d'),
        ]);
    }

    public function rules(): array
    {
        return [
            'periodo' => ['required', Rule::in(array_keys(ReporteVentas::PERIODOS))],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'periodo.required' => 'Elige si el reporte es del día, la semana o el mes.',
            'periodo.in' => 'El periodo debe ser día, semana o mes.',
            'fecha.required' => 'Elige una fecha.',
            'fecha.date_format' => 'La fecha no es válida.',
            'fecha.before_or_equal' => 'La fecha no puede ser después de hoy.',
        ];
    }

    /**
     * El reporte ya armado con los datos validados.
     */
    public function reporte(): ReporteVentas
    {
        return ReporteVentas::del($this->validated('periodo'), CarbonImmutable::parse($this->validated('fecha')));
    }
}
