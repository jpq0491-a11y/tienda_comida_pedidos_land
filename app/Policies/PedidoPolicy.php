<?php

namespace App\Policies;

use App\Models\Pedido;
use App\Models\User;

/**
 * Quién puede ver un pedido.
 * Laravel la encuentra sola por el nombre (Pedido → PedidoPolicy), no hay que registrarla.
 * Se usa con Gate::authorize('view', $pedido) en el controlador y con @can('view', $pedido) en las vistas.
 */
class PedidoPolicy
{
    /**
     * El cliente solo ve sus pedidos; el admin ve todos.
     * Un invitado nunca llega aquí: las Policies no se llaman sin sesión (y la ruta pide auth).
     */
    public function view(User $user, Pedido $pedido): bool
    {
        return $user->esAdmin() || $pedido->user_id === $user->id;
    }
}
