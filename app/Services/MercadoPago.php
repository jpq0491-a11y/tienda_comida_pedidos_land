<?php

namespace App\Services;

use App\Models\Pedido;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use RuntimeException;

/**
 * Lo único de la tienda que habla con Mercado Pago (SDK mercadopago/dx-php, Checkout Pro).
 *
 * 1. crearPago(): crea una "preferencia" (lo que se va a cobrar) y regresa la URL de la página
 *    de pago de Mercado Pago, a donde se manda al cliente.
 * 2. consultarPago(): al regresar a la tienda, pregunta a la API cómo quedó el pago.
 *    No se confía en los datos de la URL de regreso: cualquiera podría escribir status=approved.
 *
 * Está en su propia clase para que los tests la reemplacen por una falsa y no se conecten a internet.
 */
class MercadoPago
{
    /**
     * Crea el cobro del pedido en Mercado Pago y regresa la URL de su página de pago.
     */
    public function crearPago(Pedido $pedido): string
    {
        $this->configurar();
        $regreso = route('pago.regreso', $pedido);

        try {
            $preferencia = (new PreferenceClient)->create([
                // Un solo renglón por el total (productos + flete): así lo que cobra Mercado Pago
                // es exactamente el total guardado en el pedido
                'items' => [[
                    'id' => $pedido->folio,
                    'title' => 'Pedido '.$pedido->folio.' - '.config('app.name'),
                    'quantity' => 1,
                    'unit_price' => (float) $pedido->total,
                    'currency_id' => 'MXN',
                ]],
                // Con el folio se comprueba al regresar que el pago es de este pedido
                'external_reference' => $pedido->folio,
                // A dónde regresa el cliente al terminar, se apruebe o no
                'back_urls' => [
                    'success' => $regreso,
                    'failure' => $regreso,
                    'pending' => $regreso,
                ],
                // binary_mode: el pago queda aprobado o rechazado al momento, nunca "pendiente".
                // Se quitan OXXO (ticket) y transferencias (atm): se pagan días después y, sin
                // webhooks, la tienda no se enteraría. Quedan tarjeta y saldo de Mercado Pago.
                'binary_mode' => true,
                'payment_methods' => [
                    'excluded_payment_types' => [['id' => 'ticket'], ['id' => 'atm']],
                    'installments' => 1,
                ],
                'statement_descriptor' => 'CONSTRUBLOCK',
            ]);
        } catch (MPApiException $error) {
            throw $this->errorDeApi('No se pudo crear el pago', $error);
        }

        return $preferencia->init_point;
    }

    /**
     * Cómo quedó un pago, consultado directo a la API de Mercado Pago.
     *
     * @return array{estado: string, folio: ?string, monto: float}
     */
    public function consultarPago(string $pagoId): array
    {
        $this->configurar();

        try {
            $pago = (new PaymentClient)->get((int) $pagoId);
        } catch (MPApiException $error) {
            throw $this->errorDeApi("No se pudo consultar el pago {$pagoId}", $error);
        }

        return [
            'estado' => (string) $pago->status, // approved, rejected, cancelled...
            'folio' => $pago->external_reference,
            'monto' => (float) $pago->transaction_amount,
        ];
    }

    /**
     * Pone el token antes de cada llamada. Se revisa aquí y no en el constructor: así, si falta,
     * el error sale dentro del try de PagoController y el cliente ve un aviso, no una página de error.
     */
    private function configurar(): void
    {
        $token = config('services.mercadopago.access_token');
        if (blank($token)) {
            throw new RuntimeException('Falta MERCADOPAGO_ACCESS_TOKEN en el .env.');
        }

        MercadoPagoConfig::setAccessToken($token);
    }

    /**
     * El mensaje de MPApiException es genérico ("Api error"): se agrega la respuesta de la API
     * para que en storage/logs/laravel.log se vea qué pasó (por ejemplo, un token inválido).
     */
    private function errorDeApi(string $mensaje, MPApiException $error): RuntimeException
    {
        $respuesta = json_encode($error->getApiResponse()->getContent(), JSON_UNESCAPED_UNICODE);

        return new RuntimeException("{$mensaje}: {$error->getStatusCode()} {$respuesta}", 0, $error);
    }
}
