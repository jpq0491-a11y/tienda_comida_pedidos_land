<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePedidoRequest;
use App\Models\Pedido;
use App\Models\Sucursal;
use App\Services\AvisosPedido;
use App\Services\CalculadoraDistancia;
use App\Services\CalculadoraFlete;
use App\Services\Carrito;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Checkout: el cliente revisa su pedido y escribe sus datos para confirmarlo.
 */
class CheckoutController extends Controller
{
    public function create(Request $request, Carrito $carrito): View|RedirectResponse
    {
        $lineas = $carrito->lineas();

        // Sin productos no hay nada que pedir
        if ($lineas->isEmpty()) {
            return redirect()->route('carrito.index')
                ->with('error', 'Tu carrito está vacío. Agrega productos antes de hacer tu pedido.');
        }

        // Cliente con cuenta: el nombre sale de su cuenta, el teléfono de su último pedido
        // (users no tiene teléfono) y el domicilio de su último pedido a domicilio.
        // El invitado ve los campos vacíos, como siempre.
        // El operador ?-> devuelve null si no hay sesión o si todavía no tiene pedidos.
        $usuario = $request->user();
        $ultimoPedido = $usuario?->pedidos()->latest('id')->first();
        $ultimoDomicilio = $usuario?->pedidos()->where('tipo_entrega', 'domicilio')->latest('id')->first();

        return view('tienda.checkout', [
            'lineas' => $lineas,
            'total' => round($lineas->sum('subtotal'), 2),
            'sucursal' => Sucursal::first(),
            // Reglas de la entrega en obra: el JS calcula el flete en vivo con los mismos rangos
            'minimoDomicilio' => config('tienda.minimo_domicilio'),
            'rangosFlete' => config('tienda.flete'),
            'nombreSugerido' => $usuario?->name,
            'telefonoSugerido' => $ultimoPedido?->telefono,
            'domicilioSugerido' => $ultimoDomicilio,
        ]);
    }

    public function store(
        StorePedidoRequest $request,
        Carrito $carrito,
        CalculadoraDistancia $calculadora,
        CalculadoraFlete $flete,
        AvisosPedido $avisos,
    ): RedirectResponse {
        $productosAntes = count(session('carrito', []));
        $lineas = $carrito->lineas();

        if ($lineas->isEmpty()) {
            return redirect()->route('carrito.index')
                ->with('error', 'Tu carrito está vacío. Agrega productos antes de hacer tu pedido.');
        }

        // Si algo se agotó mientras llenaba el formulario, el total cambió: que lo revise antes de pedir
        if ($lineas->count() < $productosAntes) {
            return redirect()->route('checkout.create')->withInput()
                ->with('error', 'Algunos productos se agotaron y se quitaron de tu pedido. Revisa el total antes de confirmar.');
        }

        $sucursal = Sucursal::firstOrFail();
        $datos = $request->validated();

        // La distancia y el flete los calcula el servidor con las coordenadas del mapa: lo que muestra
        // el JS es solo un aviso y se podría alterar. Con "recoger" no hay distancia (null) ni flete (0).
        $distanciaKm = null;
        $costoEnvio = 0;
        if ($datos['tipo_entrega'] === 'domicilio') {
            $kilometros = $calculadora->kilometros(
                $sucursal->latitud, $sucursal->longitud, $datos['latitud'], $datos['longitud']
            );
            $distanciaKm = round($kilometros, 2);
            // Con la distancia sin redondear, igual que en StorePedidoRequest
            $costoEnvio = $flete->costo($kilometros);
        }

        // DB::transaction no es una consulta: agrupa el pedido y sus productos para que se guarden
        // todos o ninguno. Si algo falla a la mitad, no queda un pedido sin productos.
        // Con sesión, el pedido queda en la cuenta del cliente; el invitado compra igual (user_id null)
        $userId = $request->user()?->id;

        $pedido = DB::transaction(function () use ($datos, $lineas, $sucursal, $distanciaKm, $costoEnvio, $userId) {
            // Datos del formulario (ya validados: tipo_entrega y metodo_pago; la dirección y las coordenadas
            // solo si es a domicilio, y paga_con solo si además paga en efectivo) + los que decide el servidor
            $pedido = Pedido::create(array_merge($datos, [
                'folio' => $this->generarFolio(),
                'user_id' => $userId,
                'sucursal_id' => $sucursal->id,
                'distancia_km' => $distanciaKm,
                'costo_envio' => $costoEnvio,
                // total = productos + flete
                'total' => round($lineas->sum('subtotal') + $costoEnvio, 2),
                'estado' => 'pendiente',
            ]));

            // attach llena la tabla pivote detalle_pedidos con los datos extra de cada producto.
            // El precio se copia: si mañana cambia, el pedido sigue mostrando lo que se cobró.
            foreach ($lineas as $linea) {
                $pedido->productos()->attach($linea['producto']->id, [
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['producto']->precio,
                    'subtotal' => $linea['subtotal'],
                ]);
            }

            return $pedido;
        });

        // El pedido ya está guardado: se vacía el carrito. Si el pago en línea no se completa,
        // la confirmación le da el botón "Pagar ahora" para intentarlo otra vez con el mismo pedido.
        session()->forget('carrito');

        // Mercado Pago: a su página de pago. Los correos salen hasta que se apruebe (PagoController@regreso)
        if ($pedido->metodo_pago === 'mercado_pago') {
            return redirect()->route('pago.iniciar', $pedido);
        }

        $avisos->enviar($pedido);

        return redirect()->route('pedido.confirmacion', $pedido)
            ->with('exito', '¡Recibimos tu pedido! Guarda tu folio por si necesitas consultarlo.');
    }

    /**
     * Página de confirmación del pedido. La URL usa el folio ({pedido:folio}), no el id:
     * con el id cualquiera podría ver otros pedidos cambiando el número (/pedido/1, /pedido/2...),
     * el folio es aleatorio y no se puede adivinar.
     */
    public function confirmacion(Pedido $pedido): View
    {
        return view('tienda.confirmacion', ['pedido' => $pedido]);
    }

    /**
     * Folio corto y difícil de adivinar, por ejemplo CB-7K2M9QXA ("CB" de Construblock).
     * Se usará en la URL de la página de confirmación.
     */
    private function generarFolio(): string
    {
        do {
            $folio = 'CB-'.Str::upper(Str::random(8));
        } while (Pedido::where('folio', $folio)->exists());

        return $folio;
    }
}
