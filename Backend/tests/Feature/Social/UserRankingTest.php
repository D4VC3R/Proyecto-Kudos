<?php

namespace Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_mi_posicion_trae_los_kudos_de_quien_va_delante_aunque_este_en_otra_pagina(): void
    {
        User::factory()->count(9)->create(['total_kudos' => 500]);
        User::factory()->create(['total_kudos' => 80]);
        $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position.rank', 11)
            ->assertJsonPath('meta.my_position.page', 2)
            ->assertJsonPath('meta.my_position.previous_kudos', 80);
    }

    public function test_con_empate_quien_va_delante_tiene_los_mismos_kudos(): void
    {
        User::factory()->create(['total_kudos' => 90]);
        User::factory()->create(['total_kudos' => 50, 'created_at' => now()->subDay()]);
        $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position.rank', 3)
            ->assertJsonPath('meta.my_position.previous_kudos', 50);
    }

    public function test_quien_va_primero_no_tiene_a_nadie_delante(): void
    {
        User::factory()->create(['total_kudos' => 10]);
        $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position.rank', 1)
            ->assertJsonPath('meta.my_position.previous_kudos', null);
    }
}
