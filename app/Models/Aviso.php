<?php

namespace App\Models;

use Database\Factories\AvisoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso escrito en el panel y mandado al chat de Telegram (Jobs\EnviarAvisoTelegram).
 */
class Aviso extends Model
{
    /** @use HasFactory<AvisoFactory> */
    use HasFactory;

    // user_id no va aquí: se asigna con $usuario->avisos()->create(...)
    protected $fillable = [
        'mensaje',
        'enviado_at',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'enviado_at' => 'datetime',
        ];
    }

    // Admin que escribió el aviso (null si su cuenta ya no existe)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * enviado, fallo o enviando (todavía en la cola)
     */
    public function estado(): string
    {
        return match (true) {
            $this->enviado_at !== null => 'enviado',
            $this->error !== null => 'fallo',
            default => 'enviando',
        };
    }
}
