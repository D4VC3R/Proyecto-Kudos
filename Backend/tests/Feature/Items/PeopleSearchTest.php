<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesPeople;
use Tests\TestCase;

/**
 * Personas en la búsqueda de ítems (GET /api/items?search=): su página en meta.people y sus títulos entre los resultados.
 */
class PeopleSearchTest extends TestCase
{
    use CountsQueries, CreatesItems, CreatesPeople, RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = $this->createCategory();
    }

    private function createTitle(string $name, float $popularity = 1, array $attrs = []): Item
    {
        return $this->createItem($this->category, ['name' => $name, 'popularity' => $popularity, ...$attrs]);
    }

    private function search(string $text, array $params = []): array
    {
        return $this->getJson('/api/items?'.http_build_query(['search' => $text, ...$params]))->assertOk()->json();
    }

    /**
     * @param  list<string>  $people
     * @param  list<string>  $titles
     */
    private function assertFinds(string $text, array $people, array $titles): void
    {
        $response = $this->search($text);

        $this->assertSame($people, array_column($response['meta']['people'], 'name'), "Personas al buscar «{$text}».");
        $this->assertSame($titles, array_column($response['data'], 'name'), "Títulos al buscar «{$text}».");
    }

    public function test_devuelve_la_pagina_de_la_persona_y_sus_titulos_visibles(): void
    {
        $taxi = $this->createTitle('Taxi Driver', 9);
        $bronx = $this->createTitle('Una historia del Bronx', 5);
        $hidden = $this->createTitle('Oculta', 50, ['status' => Item::STATUS_INACTIVE]);
        $this->createTitle('Matrix', 99);
        $deNiro = $this->createPerson(380, [$taxi, $bronx, $hidden], ['name' => 'Robert De Niro', 'slug' => 'robert-de-niro', 'photo_path' => '/deniro.jpg']);
        $this->addCredit($bronx, $deNiro, 'director', null);

        $response = $this->search('robert de niro');

        $this->assertSame([[
            'id' => $deNiro->fresh()->uuid,
            'name' => 'Robert De Niro',
            'slug' => 'robert-de-niro',
            'photo' => $deNiro->photo(),
            'roles' => ['cast', 'director'],
        ]], $response['meta']['people']);
        $this->assertSame([
            'Taxi Driver' => ['name' => 'Robert De Niro', 'role' => 'cast'],
            'Una historia del Bronx' => ['name' => 'Robert De Niro', 'role' => 'director'],
        ], array_column($response['data'], 'searched_person', 'name'));
    }

    #[TestWith(['robert de niro'])]
    #[TestWith(['de niro'])]
    #[TestWith(['Niro'])]
    #[TestWith(['de niro robert'])]
    #[TestWith(['robert de nir'])]
    #[TestWith(['rovert de niro'])]
    #[TestWith(['deniro'])]
    #[TestWith(['rober'])]
    public function test_encuentra_a_la_persona_escrita_de_otra_forma(string $text): void
    {
        $this->createPerson(380, [$this->createTitle('Taxi Driver'), $this->createTitle('Casino')], ['name' => 'Robert De Niro']);
        $this->createPerson(381, [$this->createTitle('Matrix'), $this->createTitle('Speed')], ['name' => 'Keanu Reeves']);

        $this->assertSame(['Robert De Niro'], array_column($this->search($text)['meta']['people'], 'name'));
    }

    public function test_el_nombre_con_tildes_o_de_una_sola_palabra(): void
    {
        $this->createPerson(1, [$this->createTitle('Volver', 2), $this->createTitle('Vicky Cristina Barcelona')], ['name' => 'Penélope Cruz']);
        $this->createPerson(2, [$this->createTitle('Dune', 2), $this->createTitle('Euphoria')], ['name' => 'Zendaya']);

        $this->assertFinds('penelope cruz', ['Penélope Cruz'], ['Volver', 'Vicky Cristina Barcelona']);
        $this->assertFinds('zendaya', ['Zendaya'], ['Dune', 'Euphoria']);
    }

    public function test_un_apellido_con_una_errata(): void
    {
        $this->createPerson(1032, [$this->createTitle('Casino', 2), $this->createTitle('Taxi Driver')], ['name' => 'Martin Scorsese']);

        $this->assertFinds('scorcese', ['Martin Scorsese'], ['Casino', 'Taxi Driver']);
    }

    public function test_la_busqueda_de_un_titulo_no_se_llena_de_personas(): void
    {
        $this->createPerson(9, [
            $this->createTitle('Harry Potter', 50),
            $this->createTitle('La casa de papel', 40),
            $this->createTitle('Robert el conquistador'),
        ]);
        $others = [$this->createTitle('Matrix', 10), $this->createTitle('Speed', 10)];
        foreach (['Harry Potter', 'Robert Casa', 'Robert De Niro', 'Papel La'] as $position => $name) {
            $this->createPerson($position + 1, $others, ['name' => $name]);
        }

        // Alguien menos conocido que el título, un apellido entre más palabras, un nombre de pila y uno a medias
        $this->assertFinds('harry potter', [], ['Harry Potter']);
        $this->assertFinds('la casa', [], ['La casa de papel']);
        $this->assertFinds('robert', [], ['Robert el conquistador']);
        $this->assertFinds('matri', [], ['Matrix']);
    }

    public function test_un_destino_con_el_mismo_nombre_no_oculta_a_la_persona(): void
    {
        $this->createTitle('Washington', 689545);
        $this->createPerson(5292, [$this->createTitle('Training Day', 60), $this->createTitle('Fences', 30)], ['name' => 'Denzel Washington']);

        $this->assertFinds('washington', ['Denzel Washington'], ['Washington', 'Training Day', 'Fences']);
    }

    public function test_un_titulo_que_no_esta_no_encuentra_un_nombre_que_solo_se_le_parece(): void
    {
        $this->createPerson(1, [$this->createTitle('Speed')], ['name' => 'Anna Matray']);

        $this->assertFinds('matrix', [], []);
    }

    public function test_los_titulos_que_coinciden_por_su_nombre_van_delante_y_no_se_duplican(): void
    {
        $documentary = $this->createTitle('Descubriendo a Kubrick');
        $shining = $this->createTitle('El resplandor', 30);
        $kubrick = $this->createPerson(240, [$documentary], ['name' => 'Stanley Kubrick']);
        $this->addCredit($shining, $kubrick, 'director', null);
        $this->createTitle('Kubrik', 90);

        $this->assertFinds('kubrick', ['Stanley Kubrick'], ['Descubriendo a Kubrick', 'El resplandor', 'Kubrik']);
    }

    public function test_primero_sus_papeles_principales_y_despues_la_popularidad(): void
    {
        $eastwood = $this->createPerson(190, [], ['name' => 'Clint Eastwood']);
        foreach ([
            ['Cameo muy popular', 90, 'cast', 30],
            ['Sin posición', 80, 'cast', null],
            ['Protagonista', 10, 'cast', 0],
            ['Dirigida', 20, 'director', null],
        ] as [$name, $popularity, $role, $position]) {
            $this->addCredit($this->createTitle($name, $popularity), $eastwood, $role, $position);
        }

        $order = ['Dirigida', 'Protagonista', 'Cameo muy popular', 'Sin posición'];
        $this->assertFinds('clint eastwood', ['Clint Eastwood'], $order);

        $pages = array_map(fn (int $page) => $this->search('clint eastwood', ['per_page' => 2, 'page' => $page]), [1, 2]);
        $this->assertSame($order, array_column(array_merge(...array_column($pages, 'data')), 'name'));
    }

    public function test_de_quien_no_tiene_pagina_salen_sus_titulos(): void
    {
        $this->createPerson(1, [$this->createTitle('Taxi Driver')], ['name' => 'Jodie Foster', 'slug' => null, 'profile_synced_at' => null]);

        $this->assertFinds('jodie foster', [], ['Taxi Driver']);
        $this->assertSame('Jodie Foster', $this->search('jodie foster')['data'][0]['searched_person']['name']);
    }

    public function test_de_un_apellido_comun_salen_las_personas_mas_populares(): void
    {
        foreach (range(1, 5) as $popularity) {
            $this->createPerson($popularity, [$this->createTitle("Título {$popularity}", $popularity), $this->createTitle("Otro {$popularity}", 0)], ['name' => "Nombre{$popularity} Smith"]);
        }

        $this->assertFinds('smith', ['Nombre5 Smith', 'Nombre4 Smith', 'Nombre3 Smith'], ['Título 5', 'Título 4', 'Título 3', ...array_column(
            Item::query()->whereIn('name', ['Otro 3', 'Otro 4', 'Otro 5'])->orderBy('id')->get()->toArray(), 'name')]);
    }

    public function test_los_filtros_y_el_orden_elegido_valen_para_los_titulos_de_la_persona(): void
    {
        $series = $this->createItem($this->createCategory('series', 'Series'), ['name' => 'Zero Day']);
        $this->createPerson(380, [$this->createTitle('Taxi Driver', 9), $this->createTitle('Casino'), $series], ['name' => 'Robert De Niro']);

        $this->assertSame(['Zero Day'], array_column($this->search('de niro', ['category_slug' => 'series'])['data'], 'name'));
        $this->assertSame(['Casino', 'Taxi Driver', 'Zero Day'], array_column($this->search('de niro', ['sort_by' => 'name', 'sort_order' => 'asc'])['data'], 'name'));
    }

    public function test_sin_busqueda_la_respuesta_no_cambia(): void
    {
        $this->createPerson(380, [$this->createTitle('Taxi Driver')]);

        $response = $this->getJson('/api/items')->assertOk();

        $response->assertJsonMissingPath('meta.people');
        $response->assertJsonMissingPath('data.0.searched_person');
    }

    public function test_el_numero_de_consultas_no_depende_de_las_personas_ni_de_los_titulos(): void
    {
        $this->createPerson(1, [$this->createTitle('Uno'), $this->createTitle('Dos')], ['name' => 'Will Smith']);
        $one = $this->countQueries(fn () => $this->search('smith'));

        $items = array_map(fn (int $number) => $this->createTitle("Título {$number}"), range(1, 6));
        $this->createPerson(2, $items, ['name' => 'Maggie Smith']);
        $this->createPerson(3, $items, ['name' => 'Matt Smith']);

        $this->assertSame($one, $this->countQueries(fn () => $this->search('smith')));
    }

    public function test_encuentra_a_quien_guardo_una_version_anterior_cuando_se_rellena_su_texto(): void
    {
        $this->createPerson(380, [$this->createTitle('Taxi Driver'), $this->createTitle('Casino')], ['name' => 'Robert De Niro']);
        DB::table('people')->update(['search_text' => null]);
        $this->assertFinds('de niro', [], []);

        Person::fillMissingSearchText();

        $this->assertSame(['Robert De Niro'], array_column($this->search('de niro')['meta']['people'], 'name'));
    }
}
