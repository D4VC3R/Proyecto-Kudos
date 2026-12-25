<?php

namespace Tests\Feature\Site;

use App\Models\ItemComment;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ConnectedNotification;
use App\Notifications\ContentRemovedNotification;
use App\Services\Account\KudosService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La migración que cambia las clases de PHP guardadas por nombres cortos, y lo que lee esos datos una vez convertidos.
 */
class ShortenStoredClassNamesMigrationTest extends TestCase
{
    use CreatesConversations, CreatesItems, RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_25_000003_shorten_stored_class_names.php');
    }

    /** Pasa lo guardado a nombres de clase, como estaba antes, y lo convierte. */
    private function convert(): void
    {
        $this->migration()->down();
        $this->migration()->up();
    }

    private function contentRemoved(): ContentRemovedNotification
    {
        return new ContentRemovedNotification('comment', 'Texto', ContentRemovedNotification::ACTION_HIDDEN, 'Spam');
    }

    /** @return array<string, list<string>> */
    private function storedNames(): array
    {
        $columns = [['kudos_transactions', 'reference_type'], ['reports', 'reportable_type'], ['notifications', 'notifiable_type'], ['notifications', 'type'], ['model_has_roles', 'model_type'], ['model_has_permissions', 'model_type']];

        return collect($columns)->mapWithKeys(fn (array $column) => [
            implode('.', $column) => DB::table($column[0])->distinct()->orderBy($column[1])->pluck($column[1])->all(),
        ])->all();
    }

    public function test_convierte_todas_las_columnas_y_el_down_las_deja_como_estaban(): void
    {
        $user = $this->createAdmin();
        app(KudosService::class)->processReview($user, $this->createItem($this->createCategory())->id);
        Report::factory()->create();
        $user->notify($this->contentRemoved());
        $permission = DB::table('permissions')->insertGetId(['uuid' => fake()->uuid(), 'name' => 'prueba', 'guard_name' => 'web'], 'uuid');
        DB::table('model_has_permissions')->insert(['permission_uuid' => $permission, 'model_type' => 'user', 'model_uuid' => $user->id]);

        $this->migration()->down();
        $this->assertSame([
            'kudos_transactions.reference_type' => ['App\Models\Item'],
            'reports.reportable_type' => ['App\Models\User'],
            'notifications.notifiable_type' => ['App\Models\User'],
            'notifications.type' => ['App\Notifications\ContentRemovedNotification'],
            'model_has_roles.model_type' => ['App\Models\User'],
            'model_has_permissions.model_type' => ['App\Models\User'],
        ], $this->storedNames());

        $permissions = app(PermissionRegistrar::class);
        $permissions->getPermissions();
        $this->assertTrue($permissions->getCacheRepository()->has($permissions->cacheKey));

        $this->migration()->up();
        $this->assertFalse($permissions->getCacheRepository()->has($permissions->cacheKey));
        $this->assertSame([
            'kudos_transactions.reference_type' => ['item'],
            'reports.reportable_type' => ['user'],
            'notifications.notifiable_type' => ['user'],
            'notifications.type' => ['content_removed'],
            'model_has_roles.model_type' => ['user'],
            'model_has_permissions.model_type' => ['user'],
        ], $this->storedNames());
    }

    public function test_se_detiene_con_una_clase_desconocida_y_dice_cual(): void
    {
        Report::factory()->create();
        DB::table('reports')->update(['reportable_type' => 'App\Models\Tag']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('reports.reportable_type guarda clases desconocidas: App\Models\Tag.');

        $this->migration()->up();
    }

    public function test_un_administrador_conserva_su_rol_y_ve_los_reportes_pendientes(): void
    {
        $admin = $this->createAdmin();
        $comment = ItemComment::factory()->create(['item_id' => $this->createItem($this->createCategory())->id, 'content' => 'Reportado']);
        $report = Report::factory()->create(['reportable_type' => 'comment', 'reportable_id' => $comment->id]);
        $this->convert();

        $this->as($admin)->getJson('/api/admin/reports?status=pending&reportable_type=comment')->assertOk()
            ->assertJsonPath('data.0.reportable_type', 'comment')
            ->assertJsonPath('data.0.content.excerpt', 'Reportado');

        $this->expectException(UniqueConstraintViolationException::class);
        Report::factory()->create($report->only('reporter_id', 'reportable_type', 'reportable_id'));
    }

    public function test_el_historial_de_kudos_sigue_enlazando_el_titulo(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem($this->createCategory());
        app(KudosService::class)->processReview($user, $item->id);
        $this->convert();

        $this->as($user)->getJson('/api/profile/kudos')->assertOk()->assertJsonPath('data.0.subject.name', $item->name);
    }

    public function test_los_avisos_se_listan_y_se_purgan_con_su_plazo(): void
    {
        $user = User::factory()->create();
        $user->notify($this->contentRemoved());
        $user->notify(new ConnectedNotification(User::factory()->create()));
        $this->convert();

        $this->as($user)->getJson('/api/notifications')->assertOk()->assertJsonCount(2, 'data');

        // Los de contenido retirado duran un año; el resto, menos.
        $this->travel(200)->days();
        $this->artisan('notifications:prune')->assertSuccessful();
        $this->assertSame(['content_removed'], $user->notifications()->pluck('type')->all());
    }

    public function test_romper_una_conexion_y_borrar_la_cuenta_borran_sus_avisos(): void
    {
        [$ana, $berto, $carla] = [$this->person('ana'), $this->person('berto'), $this->person('carla')];
        $this->connected($ana, $berto);
        $this->connected($ana, $carla);
        $this->convert();
        $connectedTo = fn (User $user) => $user->notifications()->where('type', ConnectedNotification::TYPE)->get()->pluck('data.connected_user_id')->sort()->values()->all();
        $this->assertCount(2, $connectedTo($ana));

        $this->as($ana)->deleteJson("/api/connections/{$berto->id}")->assertOk();
        $this->assertSame([$carla->id], $connectedTo($ana));
        $this->assertSame([], $connectedTo($berto));

        $this->as($ana)->deleteJson('/api/profile', ['password' => 'password'])->assertOk();
        $this->assertSame([], $connectedTo($carla));
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $ana->id]);
    }
}
