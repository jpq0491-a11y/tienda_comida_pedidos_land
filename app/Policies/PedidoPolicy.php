<?php

namespace App\Policies;

use App\Models\Pedido;
use App\Models\User;

/**
 * Quién puede ver un pedido (su ticket en PDF y su teléfono en la confirmación).
 * Laravel la encuentra sola por el nombre (Pedido → PedidoPolicy), no hay que registrarla.
 * Se usa con Gate::authorize('view', $pedido) en el controlador y con @can('view', $pedido) en las vistas.
 */
class PedidoPolicy
{
    /**
     * El admin ve todos; el cliente con cuenta, solo los suyos.
     *
     * ?User: sin el signo de interrogación Laravel ni siquiera llamaría a este método para un invitado.
     * El invitado no tiene cuenta, así que solo puede ver los pedidos de invitado que hizo desde
     * este mismo navegador: CheckoutController guarda su folio en la sesión ('pedidos_invitado').
     * Otra persona con el folio no lo tiene en su sesión y recibe 403.
     */
    public function view(?User $user, Pedido $pedido): bool
    {
        if ($user === null) {
            return $pedido->user_id === null
                && in_array($pedido->folio, session('pedidos_invitado', []), true);
        }

        return $user->esAdmin() || $pedido->user_id === $user->id;
    }
}
