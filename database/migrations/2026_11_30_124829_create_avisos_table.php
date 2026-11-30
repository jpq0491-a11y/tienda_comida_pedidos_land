<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos que el admin escribe en el panel y se mandan al chat de Telegram del negocio.
 * Se guardan para tener el historial: quién lo mandó, cuándo y si llegó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avisos', function (Blueprint $table) {
            $table->id();
            // Si se borra la cuenta del admin, el aviso se conserva sin autor
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Telegram acepta hasta 4096 caracteres por mensaje; el formulario limita a 2000
            $table->text('mensaje');
            // null mientras está en la cola; se llena cuando Telegram confirma que llegó
            $table->timestamp('enviado_at')->nullable();
            // Motivo si no se pudo enviar después de los reintentos
            $table->string('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos');
    }
};
