<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePedidoRequest;
use App\Jobs\AvisarPedidoTelegram;
use App\Mail\PedidoConfirmado;
use App\Mail\PedidoNuevo;
use App\Models\Pedido;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\CalculadoraDistancia;
use App\Services\CalculadoraFlete;
use App\Services\Carrito;
use App\Services\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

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

    public function store(StorePedidoRequest $request, Carrito $carrito, CalculadoraDistancia $calculadora, CalculadoraFlete $flete): RedirectResponse
    {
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
            // Datos del formulario (ya validados, incluye tipo_entrega, y la dirección, las coordenadas
            // y paga_con solo si es a domicilio) + los que decide el servidor
            $pedido = Pedido::create(array_merge($datos, [
                'folio' => $this->generarFolio(),
                'user_id' => $userId,
                'sucursal_id' => $sucursal->id,
                'distancia_km' => $distanciaKm,
                'metodo_pago' => 'efectivo',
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

        // El pedido ya está guardado: se vacía el carrito
        session()->forget('carrito');

        // El invitado no tiene cuenta: su folio queda en la sesión para que pueda bajar su ticket
        // desde este navegador (PedidoPolicy@view). Se pierde al cerrar el navegador o la sesión.
        if ($userId === null) {
            session()->push('pedidos_invitado', $pedido->folio);
        }

        $this->avisarAdministradores($pedido);
        $this->avisarPorTelegram($pedido);
        $this->confirmarAlCliente($pedido);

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
     * Manda el correo de pedido nuevo a todos los usuarios con rol admin.
     * PedidoNuevo va en cola (ShouldQueue): aquí solo se guarda el trabajo en la tabla jobs
     * y el worker lo envía después (con reintentos si el servidor de correo falla).
     * Si ni siquiera se puede guardar en la cola, el pedido ya está guardado: se registra el error
     * en el log (storage/logs/laravel.log) y el cliente sigue a su confirmación sin ver nada raro.
     */
    private function avisarAdministradores(Pedido $pedido): void
    {
        $correos = User::where('rol', 'admin')->pluck('email');

        if ($correos->isEmpty()) {
            return;
        }

        try {
            Mail::to($correos)->send(new PedidoNuevo($pedido));
        } catch (Throwable $error) {
            report($error);
        }
    }

    /**
     * Aviso al chat de Telegram del negocio (solo si el .env tiene el token y el chat).
     * Igual que los correos: va en cola, y si no se puede guardar el trabajo solo se registra el error.
     */
    private function avisarPorTelegram(Pedido $pedido): void
    {
        if (! app(Telegram::class)->configurado()) {
            return;
        }

        try {
            AvisarPedidoTelegram::dispatch($pedido);
        } catch (Throwable $error) {
            report($error);
        }
    }

    /**
     * Manda la confirmación al correo de la cuenta del cliente. El invitado no da correo, así que no recibe nada.
     * Igual que con el admin: va en cola, y si falla al guardarse solo se registra el error.
     *
     * later(): sale 5 segundos después del aviso al admin. Mailtrap gratis rechaza dos correos
     * en el mismo segundo ("Too many emails per second"); con la espera no chocan.
     */
    private function confirmarAlCliente(Pedido $pedido): void
    {
        if ($pedido->user === null) {
            return;
        }

        try {
            Mail::to($pedido->user)->later(now()->addSeconds(5), new PedidoConfirmado($pedido));
        } catch (Throwable $error) {
            report($error);
        }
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
