<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Unidad en la que se vende el producto: el block va por pieza, la laja por m², la piedra por tonelada.
     * El precio del producto es el precio de UNA unidad. Valores válidos: Producto::UNIDADES.
     * default('pieza'): los productos que ya existían quedan por pieza.
     */
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->string('unidad', 20)->default('pieza')->after('precio');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('unidad');
        });
    }
};
