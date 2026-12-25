<?php

namespace Tests\Feature\Votes;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class EmitVoteTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    public function test_emitir_un_voto_devuelve_201_y_actualiza_el_item(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'vote')
            ->assertJsonPath('data.item_id', $item->id)
            ->assertJsonPath('meta.was_existing', false)
            ->assertJsonPath('meta.vote_type', 'vote');

        $this->assertDatabaseHas('votes', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'type' => 'vote',
            'rating' => 80,
        ]);

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(80, (float) $item->vote_avg);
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

        $first = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);
        $first->assertCreated();
        $voteId = $first->json('data.id');

        $second = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 30]);

        $second->assertOk()
            ->assertJsonPath('data.id', $voteId)
            ->assertJsonPath('meta.was_existing', true)
            ->assertJsonPath('meta.reason', 'already_voted')
            ->assertJsonPath('meta.kudos_awarded', 0);

        $this->assertDatabaseCount('votes', 1);
        $this->assertDatabaseHas('votes', ['id' => $voteId, 'user_id' => $user->id, 'rating' => 80]);

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(80, (float) $item->vote_avg);
    }

    public function test_no_se_puede_votar_un_item_inactivo(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);

        // Es 403 y no 422: StoreVoteRequest::authorize() llama a ItemPolicy::interact(), que lo niega
        // antes de que se ejecute la validación.
        $response->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertDatabaseCount('votes', 0);
    }

    #[TestWith([['type' => 'vote', 'rating' => 80]])]
    #[TestWith([['type' => 'not_interested']])]
    public function test_no_se_puede_votar_ni_omitir_un_item_borrado(array $payload): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $item->delete(); // soft delete

        $this->postJson('/api/votes', ['item_id' => $item->id, ...$payload])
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

        $response = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);

        $response->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden')
            ->assertJsonPath('error.details.ban_reason', 'Spam');

        $this->assertDatabaseCount('votes', 0);
    }

    #[TestWith([['type' => 'vote', 'rating' => 80]])]
    #[TestWith([['type' => 'not_interested']])]
    public function test_el_voto_bloquea_el_item_antes_de_comprobar_e_insertar_el_voto(array $payload): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $this->countQueries(fn () => $this->postJson('/api/votes', ['item_id' => $item->id, ...$payload])->assertCreated());

        $queries = DB::getQueryLog();
        $firstIndex = fn (string $pattern) => array_find_key($queries, fn (array $query) => preg_match($pattern, $query['query']) === 1);
        $lock = $firstIndex('/^select .*from "items".* for update$/');
        $existing = $firstIndex('/from "votes".*"user_id" = \?/');
        $insert = $firstIndex('/^insert into "votes"/');

        $this->assertNotNull($lock);
        $this->assertNotNull($existing);
        $this->assertNotNull($insert);
        $this->assertLessThan($existing, $lock);
        $this->assertLessThan($insert, $lock);
    }
}
