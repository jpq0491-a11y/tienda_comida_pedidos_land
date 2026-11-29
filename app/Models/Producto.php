<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Producto extends Model
{
    use HasFactory, SoftDeletes;

    // Unidades de venta: clave que se guarda en la columna => texto que ve el cliente ("$24.00 por pieza").
    // La validan los Form Requests con Rule::in(array_keys(Producto::UNIDADES))
    public const UNIDADES = [
        'pieza' => 'pieza',
        'm2' => 'm²',
        'tonelada' => 'tonelada',
    ];

    protected $fillable = [
        'categoria_id',
        'nombre',
        'descripcion',
        'precio',
        'unidad',
        'imagen',
        'disponible',
    ];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'disponible' => 'boolean',
        ];
    }

    // $producto->unidad_texto: "m²" en lugar de la clave "m2" que se guarda en la base de datos
    protected function unidadTexto(): Attribute
    {
        return Attribute::get(fn () => self::UNIDADES[$this->unidad] ?? $this->unidad);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    // Etiquetas del producto (M:N) usando la pivote etiqueta_producto
    public function etiquetas(): BelongsToMany
    {
        return $this->belongsToMany(Etiqueta::class);
    }

    // Pedidos en los que aparece el producto (M:N) usando detalle_pedidos como tabla pivote
    public function pedidos(): BelongsToMany
    {
        return $this->belongsToMany(Pedido::class, 'detalle_pedidos') // nombre fuera de convención
            ->withPivot('cantidad', 'precio_unitario', 'subtotal')
            ->withTimestamps();
    }
}
