<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pago en línea con Mercado Pago. metodo_pago ya existía (efectivo); ahora también puede ser mercado_pago.
 * - pago_id: número del pago en Mercado Pago (para buscarlo en su panel si hay una aclaración).
 * - pagado_at: cuándo se aprobó. null = todavía no se paga (o es en efectivo y se paga al entregar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('pago_id', 50)->nullable()->after('metodo_pago');
            $table->timestamp('pagado_at')->nullable()->after('pago_id');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn(['pago_id', 'pagado_at']);
        });
    }
};
