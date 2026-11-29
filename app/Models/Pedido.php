<?php

namespace App\Models;

use Database\Factories\PedidoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pedido extends Model
{
    /** @use HasFactory<PedidoFactory> */
    use HasFactory;

    // Estados que la tienda todavía tiene que atender
    public const ESTADOS_PENDIENTES = ['pendiente', 'preparando', 'en_camino'];

    // Estados finales: el pedido ya se cerró
    public const ESTADOS_REALIZADOS = ['entregado', 'cancelado'];

    // Formas de pago: valor en la BD => texto para el cliente
    public const METODOS_PAGO = [
        'efectivo' => 'Efectivo',
        'mercado_pago' => 'Mercado Pago',
    ];

    protected $fillable = [
        'folio',
        'user_id',
        'sucursal_id',
        'nombre_cliente',
        'telefono',
        'tipo_entrega',
        'calle',
        'numero_exterior',
        'numero_interior',
        'colonia',
        'referencia',
        'latitud',
        'longitud',
        'distancia_km',
        'metodo_pago',
        'pago_id',
        'pagado_at',
        'paga_con',
        'costo_envio',
        'total',
        'estado',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'latitud' => 'float',
            'longitud' => 'float',
            'distancia_km' => 'float',
            'paga_con' => 'decimal:2',
            'costo_envio' => 'decimal:2',
            'total' => 'decimal:2',
            'pagado_at' => 'datetime',
        ];
    }

    /**
     * true si eligió Mercado Pago y todavía no se aprueba el pago: $pedido->espera_pago.
     * Con efectivo no hay nada que esperar en línea: se paga al recoger o al recibir.
     */
    protected function esperaPago(): Attribute
    {
        return Attribute::get(fn () => $this->metodo_pago === 'mercado_pago' && $this->pagado_at === null);
    }

    /**
     * Lo que suman los productos, sin el flete: $pedido->subtotal_productos.
     * total ya incluye el flete (costo_envio).
     */
    protected function subtotalProductos(): Attribute
    {
        return Attribute::get(fn () => round($this->total - $this->costo_envio, 2));
    }

    /**
     * Cambio que hay que llevarle al cliente: $pedido->cambio.
     * null si no dijo con cuánto paga (paga con el monto exacto o recoge en sucursal).
     */
    protected function cambio(): Attribute
    {
        return Attribute::get(fn () => $this->paga_con === null
            ? null
            : round($this->paga_con - $this->total, 2));
    }

    /**
     * Dirección armada en una línea: $pedido->direccion_completa,
     * por ejemplo "Av. Juárez 120 int. 4, col. Centro". La referencia se muestra aparte.
     */
    protected function direccionCompleta(): Attribute
    {
        return Attribute::get(fn () => $this->calle === null
            ? null
            : $this->calle.' '.$this->numero_exterior
                .($this->numero_interior ? ' int. '.$this->numero_interior : '')
                .', col. '.$this->colonia);
    }

    // Scope local: Pedido::pendientes()->get()
    #[Scope]
    protected function pendientes(Builder $query): void
    {
        $query->whereIn('estado', self::ESTADOS_PENDIENTES);
    }

    // Scope local: Pedido::realizados()->get()
    #[Scope]
    protected function realizados(Builder $query): void
    {
        $query->whereIn('estado', self::ESTADOS_REALIZADOS);
    }

    // Renglones del pedido (producto, cantidad, precio)
    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class);
    }

    // Productos del pedido (M:N) usando detalle_pedidos como tabla pivote
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'detalle_pedidos') // nombre fuera de convención
            ->withPivot('cantidad', 'precio_unitario', 'subtotal')
            ->withTimestamps()
            ->withTrashed(); // para que los pedidos viejos sigan mostrando productos borrados
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    // Cuenta del cliente que hizo el pedido; null si compró como invitado
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
