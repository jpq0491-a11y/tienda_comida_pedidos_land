<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAvisoRequest;
use App\Jobs\EnviarAvisoTelegram;
use App\Models\Aviso;
use App\Services\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

/**
 * Avisos al chat de Telegram del negocio: el admin escribe una noticia en el panel y se manda.
 * Solo index (formulario + historial) y store: un aviso enviado no se edita ni se borra.
 */
class AvisoController extends Controller
{
    public function index(Telegram $telegram): View
    {
        return view('admin.avisos.index', [
            // with('user'): el nombre del autor sin una consulta por aviso (N+1)
            'avisos' => Aviso::with('user')->latest('id')->paginate(15),
            'telegramConfigurado' => $telegram->configurado(),
        ]);
    }

    public function store(StoreAvisoRequest $request, Telegram $telegram): RedirectResponse
    {
        if (! $telegram->configurado()) {
            return back()->withInput()
                ->with('error', 'Telegram no está configurado: falta TELEGRAM_BOT_TOKEN o TELEGRAM_CHAT_ID en el .env.');
        }

        // Se guarda primero: si Telegram falla, queda en el historial con el motivo
        $aviso = $request->user()->avisos()->create($request->validated());

        try {
            EnviarAvisoTelegram::dispatch($aviso);
        } catch (Throwable $error) {
            report($error);
            $aviso->update(['error' => 'No se pudo poner en la cola de envío.']);

            return redirect()->route('admin.avisos.index')
                ->with('error', 'El aviso se guardó, pero no se pudo enviar. Inténtalo de nuevo.');
        }

        return redirect()->route('admin.avisos.index')
            ->with('exito', 'El aviso se está enviando a Telegram.');
    }
}
