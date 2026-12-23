<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory para la creación de categorías.
 *
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * El nombre lleva un número para no chocar con las categorías que los tests y los seeders crean a mano.
     */
    public function definition(): array
    {
        $name = 'Categoría '.fake()->unique()->numberBetween(1, 99999999);

        return [
            'name' => $name,
            'description' => fake()->sentence(),
            'slug' => Str::slug($name),
            'image' => fake()->imageUrl(),
        ];
    }
}
