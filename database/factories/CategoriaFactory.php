<?php

namespace Database\Factories;

use App\Models\Categoria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->randomElement(['Blocks', 'Tabicones', 'Concreto', 'Piedra', 'Adoquines', 'Postes']),
            'orden' => fake()->numberBetween(1, 10),
        ];
    }
}
