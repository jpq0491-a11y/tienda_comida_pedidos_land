<?php

namespace App\Services;

/**
 * Calcula el costo del flete según la distancia desde la planta, por rangos:
 * con los rangos de config/tienda.php, 0 a 10 km cuesta $300, de 10 a 20 km $500 y de 20 a 30 km $800.
 *
 * Está en su propia clase (como CalculadoraDistancia) para usarla en el checkout y en la validación,
 * y para probarla sola con un test unitario pasándole otros rangos.
 */
class CalculadoraFlete
{
    /** @var array<int, array{hasta_km: float|int, costo: float|int}> */
    private array $rangos;

    /**
     * Sin rangos se usan los de config/tienda.php (así la crea Laravel con app(CalculadoraFlete::class)).
     */
    public function __construct(?array $rangos = null)
    {
        $this->rangos = $rangos ?? config('tienda.flete');
    }

    public function costo(float $kilometros): float
    {
        foreach ($this->rangos as $rango) {
            if ($kilometros <= $rango['hasta_km']) {
                return (float) $rango['costo'];
            }
        }

        // Más lejos que el último rango: se cobra el último. Normalmente no pasa,
        // porque StorePedidoRequest rechaza las ubicaciones fuera del radio de entrega.
        return (float) end($this->rangos)['costo'];
    }
}
