<?php

namespace Tests\Feature\Votes;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class EmitVoteTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_emitir_un_voto_devuelve_201_y_actualiza_el_item(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'vote')
            ->assertJsonPath('data.item_id', $item->id)
            ->assertJsonPath('meta.was_existing', false)
            ->assertJsonPath('meta.vote_type', 'vote');

        $this->assertDatabaseHas('votes', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'type' => 'vote',
            'score' => 8,
        ]);

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(8.0, (float) $item->vote_avg);
    }

    public function test_emitir_y_cambiar_un_voto_devuelven_el_item(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $expected = [
            'id' => $item->id,
            'name' => $item->name,
            'images' => $item->images,
            'category_id' => $item->category_id,
            'released_at' => $item->released_at?->toDateString(),
        ];

        $created = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);
        $created->assertCreated();
        $this->assertEquals($expected, $created->json('data.item'));

        $updated = $this->putJson('/api/votes/'.$created->json('data.id'), ['rating' => 40]);
        $updated->assertOk();
        $this->assertEquals($expected, $updated->json('data.item'));
    }

    public function test_un_voto_duplicado_devuelve_el_existente_y_no_suma(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $first = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8]);
        $first->assertCreated();
        $voteId = $first->json('data.id');

        $second = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 3]);

        $second->assertOk()
            ->assertJsonPath('data.id', $voteId)
            ->assertJsonPath('meta.was_existing', true)
            ->assertJsonPath('meta.reason', 'already_voted')
            ->assertJsonPath('meta.kudos_awarded', 0);

        $this->assertDatabaseCount('votes', 1);
        $this->assertDatabaseHas('votes', ['id' => $voteId, 'user_id' => $user->id, 'score' => 8]);

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(8.0, (float) $item->vote_avg);
    }

    public function test_un_skip_no_cambia_la_media_ni_el_contador(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory(), ['vote_avg' => 7, 'vote_count' => 2]);

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'skip']);

        // Skip se guarda como not_interested.
        $response->assertCreated()
            ->assertJsonPath('meta.vote_type', 'not_interested')
            ->assertJsonPath('meta.kudos_awarded', 0);

        $item = $item->fresh();
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertEquals(7.0, (float) $item->vote_avg);

        $this->assertDatabaseHas('votes', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'type' => 'not_interested',
            'score' => null,
        ]);
        $this->assertDatabaseCount('kudos_transactions', 0);
    }

    public function test_no_se_puede_votar_un_item_inactivo(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8]);

        // Es 403 y no 422: StoreVoteRequest::authorize() llama a ItemPolicy::interact(), que lo niega
        // antes de que se ejecute la validación.
        $response->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_un_item_id_que_no_es_un_uuid_da_422(): void
    {
        $this->actingAsUser();

        $this->postJson('/api/votes', ['item_id' => '123', 'type' => 'vote', 'score' => 8])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['item_id']]]);
    }

    public function test_no_se_puede_votar_un_item_borrado(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $item->delete(); // soft delete

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.message', 'El ítem no existe o ya no está disponible.')
            ->assertJsonStructure(['error' => ['details' => ['item_id']]]);

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_no_se_puede_omitir_un_item_borrado(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $item->delete(); // soft delete

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'skip'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.message', 'El ítem no existe o ya no está disponible.')
            ->assertJsonStructure(['error' => ['details' => ['item_id']]]);

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_un_usuario_baneado_no_puede_votar(): void
    {
        $this->actingAsUser([
            'is_banned' => true,
            'banned_at' => now(),
            'banned_until' => null,
            'ban_reason' => 'Spam',
        ]);
        $item = $this->createItem($this->createCategory());

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8]);

        $response->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden')
            ->assertJsonPath('error.details.ban_reason', 'Spam');

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_el_voto_bloquea_el_item_antes_de_comprobar_e_insertar_el_voto(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8])
            ->assertCreated();

        $queries = array_column(DB::getQueryLog(), 'query');

        [$lockIndex, $existingIndex, $insertIndex] = $this->voteQueryIndexes($queries);

        $this->assertNotNull($lockIndex);
        $this->assertNotNull($existingIndex);
        $this->assertNotNull($insertIndex);
        $this->assertLessThan($existingIndex, $lockIndex);
        $this->assertLessThan($insertIndex, $lockIndex);

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(8.0, (float) $item->vote_avg);
    }

    public function test_un_skip_tambien_bloquea_el_item_antes_de_insertar(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'skip'])
            ->assertCreated();

        $queries = array_column(DB::getQueryLog(), 'query');

        [$lockIndex, $existingIndex, $insertIndex] = $this->voteQueryIndexes($queries);

        $this->assertNotNull($lockIndex);
        $this->assertNotNull($existingIndex);
        $this->assertNotNull($insertIndex);
        $this->assertLessThan($insertIndex, $lockIndex);
        $this->assertLessThan($existingIndex, $lockIndex);
    }

    /**
     * Índices (en el query log) del bloqueo del ítem, de la comprobación del voto existente y del INSERT del voto.
     *
     * @return array{0: ?int, 1: ?int, 2: ?int}
     */
    private function voteQueryIndexes(array $queries): array
    {
        return [
            $this->firstQueryIndex($queries, fn (string $sql) => str_starts_with($sql, 'select')
                && str_contains($sql, 'from "items"')
                && str_ends_with(rtrim($sql), 'for update')),
            $this->firstQueryIndex($queries, fn (string $sql) => str_contains($sql, 'from "votes"')
                && str_contains($sql, '"user_id" = ?')),
            $this->firstQueryIndex($queries, fn (string $sql) => str_starts_with($sql, 'insert into "votes"')),
        ];
    }

    private function firstQueryIndex(array $queries, callable $matches): ?int
    {
        foreach ($queries as $index => $sql) {
            if ($matches(strtolower($sql))) {
                return $index;
            }
        }

        return null;
    }
}
