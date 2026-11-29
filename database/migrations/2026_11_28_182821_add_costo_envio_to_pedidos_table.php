<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Flete cobrado en el pedido (0 si recoge en planta). Se guarda, igual que el precio de cada producto:
     * si mañana cambian los rangos de flete, el pedido sigue mostrando lo que se cobró.
     * total = productos + costo_envio.
     */
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->decimal('costo_envio', 8, 2)->default(0)->after('paga_con');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn('costo_envio');
        });
    }
};
