<?php

namespace Tests\Feature\Site;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategorySeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Http::fake();
        $this->seed(CategorySeeder::class);
    }

    public function test_siembra_solo_las_cuatro_categorias_nuevas_en_orden(): void
    {
        $this->assertSame(
            ['peliculas', 'series', 'videojuegos', 'destinos'],
            Category::query()->orderBy('sort_order')->pluck('slug')->all()
        );
    }

    public function test_las_cuatro_quedan_activas_con_su_icono_y_su_esquema_de_atributos(): void
    {
        $expected = [
            'peliculas' => ['clapperboard', TmdbMovieProvider::ATTRIBUTE_SCHEMA],
            'series' => ['tv', TmdbTvProvider::ATTRIBUTE_SCHEMA],
            'videojuegos' => ['gamepad-2', IgdbGameProvider::ATTRIBUTE_SCHEMA],
            'destinos' => ['map-pin', WikidataPlaceProvider::ATTRIBUTE_SCHEMA],
        ];

        foreach (array_keys($expected) as $position => $slug) {
            [$icon, $schema] = $expected[$slug];
            $category = Category::query()->where('slug', $slug)->firstOrFail();

            $this->assertTrue($category->is_active);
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

    public function test_volver_a_sembrar_no_duplica_categorias(): void
    {
        $this->seed(CategorySeeder::class);

        $this->assertSame(4, Category::query()->count());
    }

    public function test_las_descripciones_presentan_todo_lo_que_ofrece_kudos(): void
    {
        $expected = [
            'peliculas' => 'Estrenos, clásicos y joyas por descubrir: puntúa las que has visto, apunta las pendientes y mira qué opina la comunidad.',
            'series' => 'De las que se ven de un tirón a las que duran temporadas: puntúa, apunta las siguientes y compara tu nota con la de la comunidad.',
            'videojuegos' => 'Grandes sagas, indies y clásicos de todas las plataformas: puntúa los que has jugado, guarda los pendientes y mira el ranking.',
            'destinos' => 'Ciudades y países de todo el mundo: puntúa los que conoces, guarda los que quieres visitar y descubre los favoritos de la comunidad.',
        ];

        foreach ($expected as $slug => $description) {
            $this->assertSame($description, Category::query()->where('slug', $slug)->value('description'));
        }
    }
}
