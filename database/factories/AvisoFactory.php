<?php

namespace Database\Factories;

use App\Models\Aviso;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Aviso>
 *
 * Aviso::factory()->create()            todavía en la cola
 * Aviso::factory()->enviado()->create() ya llegó a Telegram
 * Aviso::factory()->fallido()->create() no se pudo enviar
 */
class AvisoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->admin(),
            'mensaje' => fake()->sentence(12),
        ];
    }

    public function enviado(): static
    {
        return $this->state(fn () => ['enviado_at' => now()]);
    }

    public function fallido(): static
    {
        return $this->state(fn () => ['error' => 'Bad Request: chat not found']);
    }
}
