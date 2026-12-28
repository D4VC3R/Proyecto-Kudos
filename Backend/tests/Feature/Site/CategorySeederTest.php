<?php

namespace Tests\Feature\Site;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\MusicBrainzAlbumProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class CategorySeederTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Http::fake();
        $this->seed(CategorySeeder::class);
    }

    public function test_siembra_solo_las_cinco_categorias_en_orden(): void
    {
        $this->assertSame(
            ['peliculas', 'series', 'videojuegos', 'destinos', 'musica'],
            Category::query()->orderBy('sort_order')->pluck('slug')->all()
        );
    }

    public function test_quedan_activas_salvo_musica_con_su_icono_y_su_esquema_de_atributos(): void
    {
        $expected = [
            'peliculas' => ['clapperboard', TmdbMovieProvider::ATTRIBUTE_SCHEMA],
            'series' => ['tv', TmdbTvProvider::ATTRIBUTE_SCHEMA],
            'videojuegos' => ['gamepad-2', IgdbGameProvider::ATTRIBUTE_SCHEMA],
            'destinos' => ['map-pin', WikidataPlaceProvider::ATTRIBUTE_SCHEMA],
            'musica' => ['disc-3', MusicBrainzAlbumProvider::ATTRIBUTE_SCHEMA],
        ];

        foreach (array_keys($expected) as $position => $slug) {
            [$icon, $schema] = $expected[$slug];
            $category = Category::query()->where('slug', $slug)->firstOrFail();

            $this->assertSame($slug !== 'musica', $category->is_active);
            $this->assertSame($position + 1, $category->sort_order);
            $this->assertSame($icon, $category->icon);
            // assertEquals: jsonb no conserva el orden de las claves.
            $this->assertEquals($schema, $category->attribute_schema);
        }
    }

    public function test_siembra_las_categorias_sin_portada_y_sin_peticiones(): void
    {
        $this->assertSame(0, Category::query()->whereNotNull('image')->count());
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_volver_a_sembrar_no_duplica_categorias_ni_oculta_musica_si_ya_tiene_titulos(): void
    {
        $music = Category::query()->where('slug', 'musica')->firstOrFail();
        $this->createItem($music);

        $this->seed(CategorySeeder::class);

        $this->assertSame(5, Category::query()->count());
        $this->assertTrue($music->fresh()->is_active);
    }

    public function test_la_migracion_crea_musica_como_el_seeder_en_una_base_ya_sembrada(): void
    {
        $columns = ['name', 'description', 'image', 'icon', 'sort_order', 'is_active', 'attribute_schema'];
        $seeded = Category::query()->where('slug', 'musica')->firstOrFail()->only($columns);
        $migration = require database_path('migrations/2026_12_25_000009_add_musica_category.php');

        $migration->down();
        $this->assertDatabaseMissing('categories', ['slug' => 'musica']);

        $migration->up();
        $this->assertEquals($seeded, Category::query()->where('slug', 'musica')->firstOrFail()->only($columns));
    }

    public function test_las_descripciones_presentan_todo_lo_que_ofrece_kudos(): void
    {
        $expected = [
            'peliculas' => 'Estrenos, clásicos y joyas por descubrir: puntúa las que has visto, apunta las pendientes y mira qué opina la comunidad.',
            'series' => 'De las que se ven de un tirón a las que duran temporadas: puntúa, apunta las siguientes y compara tu nota con la de la comunidad.',
            'videojuegos' => 'Grandes sagas, indies y clásicos de todas las plataformas: puntúa los que has jugado, guarda los pendientes y mira el ranking.',
            'destinos' => 'Ciudades y países de todo el mundo: puntúa los que conoces, guarda los que quieres visitar y descubre los favoritos de la comunidad.',
            'musica' => 'Discos de siempre y novedades de todos los géneros: puntúa los que has escuchado, guarda los pendientes y descubre los favoritos de la comunidad.',
        ];

        foreach ($expected as $slug => $description) {
            $this->assertSame($description, Category::query()->where('slug', $slug)->value('description'));
        }
    }
}
