<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Manda mensajes al chat del negocio con la API de bots de Telegram (https://core.telegram.org/bots/api).
 * No usa paquetes: es una petición HTTP con el cliente de Laravel (Http).
 *
 * Se configura en el .env con TELEGRAM_BOT_TOKEN y TELEGRAM_CHAT_ID (config/services.php).
 */
class Telegram
{
    private const API = 'https://api.telegram.org/bot';

    /**
     * Sin token o sin chat no se manda nada (por ejemplo, en las pruebas o si el negocio no usa Telegram).
     */
    public function configurado(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.chat_id'));
    }

    /**
     * Manda un mensaje con formato HTML de Telegram (<b>, <i>, <a href>).
     * El texto que viene del usuario se debe escapar con e() antes de armar el mensaje.
     *
     * @throws RequestException si Telegram responde con error (token inválido, chat que no existe...)
     */
    public function enviarMensaje(string $html): void
    {
        Http::timeout(10)
            ->post($this->url('sendMessage'), [
                'chat_id' => config('services.telegram.chat_id'),
                'text' => $html,
                'parse_mode' => 'HTML',
                // Sin vista previa del enlace al panel (en local no existe para Telegram)
                'link_preview_options' => ['is_disabled' => true],
            ])
            ->throw();
    }

    /**
     * Manda un archivo (por ejemplo el PDF de un reporte) con un texto corto debajo.
     * Telegram permite hasta 1024 caracteres en el texto (caption) y 50 MB en el archivo.
     *
     * @throws RequestException si Telegram responde con error
     */
    public function enviarDocumento(string $contenido, string $nombreArchivo, string $html): void
    {
        // attach() manda la petición como multipart/form-data, como un formulario con un archivo
        Http::timeout(30)
            ->attach('document', $contenido, $nombreArchivo)
            ->post($this->url('sendDocument'), [
                'chat_id' => config('services.telegram.chat_id'),
                'caption' => $html,
                'parse_mode' => 'HTML',
            ])
            ->throw();
    }

    private function url(string $metodo): string
    {
        return self::API.config('services.telegram.token').'/'.$metodo;
    }
}
