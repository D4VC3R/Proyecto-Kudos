<?php

namespace Tests\Feature\Social;

use App\Models\Category;
use App\Models\Item;
use App\Models\Message;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\ConnectionService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * «Recomiéndaselo»: un título enviado por el chat. Es un mensaje más, así que las reglas comunes se prueban en ChatTest.
 */
class RecommendationTest extends TestCase
{
    use CreatesConversations, InteractsWithUsers, RefreshDatabase;

    private User $ana;

    private User $berto;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->person('ana');
        $this->berto = $this->person('berto');
        $this->connected($this->ana, $this->berto);
        $this->item = Item::factory()->create(['name' => 'Arrival', 'category_id' => Category::factory()->create()->id]);
    }

    public function test_la_ficha_dice_si_hay_a_quien_recomendarla(): void
    {
        $ficha = "/api/items/{$this->item->id}";
        $this->getJson($ficha)->assertOk()->assertJsonMissingPath('data.can_recommend');
        $this->as($this->ana)->getJson($ficha)->assertJsonPath('data.can_recommend', true);

        app(ConnectionService::class)->disconnect($this->berto, $this->ana);
        $this->getJson($ficha)->assertJsonPath('data.can_recommend', false);
    }

    public function test_llega_con_la_ficha_y_el_voto_de_quien_la_mira(): void
    {
        Vote::factory()->byUser($this->ana)->forItem($this->item)->create();

        $sent = $this->recommend('Te va a encantar')->assertJsonPath('data.body', 'Te va a encantar')
            ->assertJsonPath('data.item.id', $this->item->id);
        $this->assertNotNull($sent->json('data.item.user_vote'));

        // El voto de quien la envía no se le enseña a quien la recibe
        $this->as($this->berto)->getJson($this->url($this->ana))->assertOk()
            ->assertJsonPath('data.0.item.name', 'Arrival')
            ->assertJsonPath('data.0.item.category.slug', $this->item->category->slug)
            ->assertJsonMissingPath('data.0.item.user_vote');

        $this->postJson('/api/votes', ['item_id' => $this->item->id, 'type' => 'want'])->assertCreated();
        $this->getJson($this->url($this->ana))->assertJsonPath('data.0.item.user_vote.type', 'want');
    }

    public function test_puede_ir_sin_frase_y_un_mensaje_normal_no_lleva_ficha(): void
    {
        $this->recommend(null)->assertJsonPath('data.body', '');
        $this->send($this->ana, $this->berto, 'Hola')->assertJsonMissingPath('data.item');

        $this->as($this->ana)->postJson($this->url($this->berto), ['client_id' => (string) Str::uuid(), 'item_id' => null])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.body.0', 'Escribe un mensaje.');
    }

    /**
     * @return array<string, array{Closure(Item): mixed}>
     */
    public static function withdrawals(): array
    {
        return [
            'ficha inactiva' => [fn (Item $item) => $item->update(['status' => Item::STATUS_INACTIVE])],
            'ficha borrada' => [fn (Item $item) => $item->delete()],
            'categoría inactiva' => [fn (Item $item) => $item->category->update(['is_active' => false])],
        ];
    }

    #[DataProvider('withdrawals')]
    public function test_si_la_ficha_se_retira_el_mensaje_sigue_sin_ella_y_ya_no_se_puede_recomendar(Closure $withdraw): void
    {
        $this->recommend('Mira esto');
        $withdraw($this->item);

        $response = $this->as($this->berto)->getJson($this->url($this->ana))->assertOk()
            ->assertJsonPath('data.0.body', 'Mira esto');
        $this->assertArrayHasKey('item', $response->json('data.0'));
        $this->assertNull($response->json('data.0.item'));
        $this->assertStringNotContainsString('Arrival', $response->getContent());

        $this->recommend('Otra vez', 422)->assertJsonPath('error.details.item_id.0', 'Este título ya no está disponible.');
    }

    public function test_solo_se_recomienda_a_una_conexion(): void
    {
        $carla = $this->person('carla');
        $this->as($carla)->postJson($this->url($this->berto), $this->payload('Hola'))->assertNotFound();

        app(ConnectionService::class)->disconnect($this->berto, $this->ana);
        $this->recommend('Hola', 404);

        $this->assertDatabaseEmpty('messages');
    }

    public function test_cuenta_para_el_limite_de_envios(): void
    {
        foreach (range(1, 20) as $ignored) {
            $this->recommend(null);
        }

        $this->recommend(null, 429);
    }

    public function test_leer_muchas_recomendaciones_cuesta_lo_mismo_que_una(): void
    {
        $this->recommend(null);
        $one = $this->countReadQueries();
        foreach (range(1, 4) as $ignored) {
            $this->item = Item::factory()->create(['category_id' => Category::factory()->create()->id]);
            $this->recommend(null);
        }

        $this->assertSame($one, $this->countReadQueries());
    }

    public function test_el_reporte_guarda_el_titulo_aunque_la_ficha_se_retire(): void
    {
        $this->recommend(null);
        $this->item->delete();
        $this->as($this->berto)->postJson('/api/reports', [
            'reportable_type' => 'message',
            'reportable_id' => Message::query()->sole()->id,
            'reason' => 'spam',
        ])->assertCreated();

        $this->actingAsAdmin();
        $this->getJson('/api/admin/reports?reportable_type=message')->assertOk()
            ->assertJsonPath('data.0.content.excerpt', 'Arrival')
            ->assertJsonPath('data.0.content.messages.0.item_name', 'Arrival');
    }

    public function test_la_exportacion_dice_que_titulo_se_recomendo(): void
    {
        $this->recommend('Mira esto');
        $this->item->delete();

        $this->as($this->ana)->getJson('/api/profile/export')->assertOk()
            ->assertJsonPath('data.sent_messages.0.item_id', $this->item->id)
            ->assertJsonPath('data.sent_messages.0.item_name', 'Arrival');
        $this->as($this->berto)->getJson('/api/profile/export')->assertJsonPath('data.sent_messages', []);
    }

    private function recommend(?string $body, int $status = 201): TestResponse
    {
        return $this->as($this->ana)->postJson($this->url($this->berto), $this->payload($body))->assertStatus($status);
    }

    /**
     * @return array<string, string|null>
     */
    private function payload(?string $body): array
    {
        return ['client_id' => (string) Str::uuid(), 'body' => $body, 'item_id' => $this->item->id];
    }

    private function url(User $partner): string
    {
        return "/api/conversations/{$partner->id}/messages";
    }

    private function countReadQueries(): int
    {
        $this->as($this->berto);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($this->url($this->ana))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
