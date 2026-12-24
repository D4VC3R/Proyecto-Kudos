<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory para generar datos de prueba para el modelo Vote.
 *
 * @extends Factory<Vote>
 */
class VoteFactory extends Factory
{
    protected $model = Vote::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'item_id' => Item::factory(),
            'type' => Vote::TYPE_VOTE,
            'score' => 7,
        ];
    }

    public function forItem(Item $item): static
    {
        return $this->state(['item_id' => $item->id]);
    }

    public function byUser(User $user): static
    {
        return $this->state(['user_id' => $user->id]);
    }

    /**
     * Voto con nota de 0 a 10; admite medios puntos.
     */
    public function rated(float $score): static
    {
        return $this->state(['type' => Vote::TYPE_VOTE, 'score' => $score]);
    }

    /**
     * Voto sin nota de cualquiera de los otros tipos.
     */
    public function unrated(string $type): static
    {
        return $this->state(['type' => $type, 'score' => null]);
    }

    public function want(): static
    {
        return $this->unrated(Vote::TYPE_WANT);
    }

    public function notInterested(): static
    {
        return $this->unrated(Vote::TYPE_NOT_INTERESTED);
    }
}
