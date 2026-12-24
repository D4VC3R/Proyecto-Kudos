<?php

namespace Tests\Feature\Account;

use App\Notifications\LevelReachedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Niveles por kudos totales.
 */
class KudosLevelTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    #[TestWith([0, 1, 'Espectador', 'Aficionado', 500])]
    #[TestWith([499, 1, 'Espectador', 'Aficionado', 1])]
    #[TestWith([500, 2, 'Aficionado', 'Entendido', 2000])]
    #[TestWith([2500, 3, 'Entendido', 'Crítico', 7500])]
    #[TestWith([49999, 4, 'Crítico', 'Leyenda', 1])]
    #[TestWith([50000, 5, 'Leyenda', null, null])]
    public function test_el_nivel_sale_en_los_dos_perfiles_y_en_el_ranking(int $kudos, int $number, string $name, ?string $next, ?int $missing): void
    {
        $user = $this->actingAsUser(['total_kudos' => $kudos]);
        $user->profile->update(['is_public' => true]);
        $level = ['number' => $number, 'name' => $name, 'min_kudos' => config('kudos.levels')[$name]];

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.level', $level)
            ->assertJsonPath('data.next_level.name', $next)
            ->assertJsonPath('data.next_level.missing_kudos', $missing);
        $this->getJson("/api/users/{$user->username}")
            ->assertOk()
            ->assertJsonPath('data.level', $level)
            ->assertJsonMissingPath('data.next_level');
        $this->getJson('/api/users/ranking')->assertOk()->assertJsonPath('data.top_page.0.level', $level);
    }

    public function test_subir_de_nivel_avisa_una_vez(): void
    {
        config(['kudos.rewards.first_rating_in_category' => 0]);
        $category = $this->createCategory();
        // Con 2 kudos por voto: 498, 500 y 502.
        $user = $this->actingAsUser(['total_kudos' => 496]);

        foreach ([0, 1, 1] as $notices) {
            $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => 80])->assertCreated();
            $this->assertSame($notices, $user->notifications()->where('type', LevelReachedNotification::class)->count());
        }

        $this->assertSame('Ya eres «Aficionado».', $user->notifications()->sole()->data['message']);
    }
}
