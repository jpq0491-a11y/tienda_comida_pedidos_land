<?php

namespace App\Jobs;

use App\Models\Aviso;
use App\Services\Telegram;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Manda al chat de Telegram un aviso escrito en el panel (AvisoController@store).
 * Si llega, guarda la hora en enviado_at; si falla los 3 intentos, guarda el motivo en error.
 */
class EnviarAvisoTelegram implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public $backoff = [10, 30];

    public function __construct(public Aviso $aviso)
    {
        //
    }

    public function handle(Telegram $telegram): void
    {
        if (! $telegram->configurado()) {
            $this->aviso->update(['error' => 'Telegram no está configurado en el .env.']);

            return;
        }

        $this->aviso->load('user');

        $telegram->enviarMensaje($this->mensaje());

        $this->aviso->update(['enviado_at' => now(), 'error' => null]);
    }

    /**
     * Laravel lo llama cuando ya no quedan reintentos.
     */
    public function failed(?Throwable $error): void
    {
        $this->aviso->update([
            'error' => Str::limit($error?->getMessage() ?? 'Error desconocido', 250),
        ]);
    }

    /**
     * El texto del admin pasa por e() para que un "<" no rompa el formato HTML de Telegram.
     */
    public function mensaje(): string
    {
        $autor = $this->aviso->user?->name;

        return '📢 <b>Aviso</b>'."\n\n"
            .e($this->aviso->mensaje)
            .($autor ? "\n\n— ".e($autor) : '');
    }
}
