<?php

namespace Tests\Feature\Site;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Índices de las claves foráneas y de los órdenes por categoría. PostgreSQL no indexa las claves foráneas por sí
 * solo; sin ellos, los filtros y los ON DELETE recorren la tabla entera.
 */
class IndexesTest extends TestCase
{
    use RefreshDatabase;

    private function indexDefinition(string $table, string $index): ?string
    {
        return DB::table('pg_indexes')
            ->where('tablename', $table)
            ->where('indexname', $index)
            ->value('indexdef');
    }

    public function test_las_claves_foraneas_consultadas_tienen_indice(): void
    {
        $this->assertStringContainsString('(creator_id)', (string) $this->indexDefinition('items', 'items_creator_id_index'));
        $this->assertStringContainsString('(user_id)', (string) $this->indexDefinition('kudos_transactions', 'kudos_transactions_user_id_index'));
        $this->assertStringContainsString('(item_id)', (string) $this->indexDefinition('list_items', 'list_items_item_id_index'));
    }

    public function test_los_ordenes_del_listado_tienen_indice_compuesto(): void
    {
        $this->assertStringContainsString(
            '(category_id, status, popularity)',
            (string) $this->indexDefinition('items', 'items_category_id_status_popularity_index'),
        );
        $this->assertStringContainsString(
            '(category_id, status, created_at)',
            (string) $this->indexDefinition('items', 'items_category_id_status_created_at_index'),
        );
        $this->assertStringContainsString(
            '(category_id, status, vote_count)',
            (string) $this->indexDefinition('items', 'items_category_id_status_vote_count_index'),
        );
        $this->assertStringContainsString(
            '(category_id, status, released_at DESC NULLS LAST)',
            (string) $this->indexDefinition('items', 'items_category_id_status_released_at_desc_index'),
        );
    }

    public function test_el_indice_no_parcial_de_categoria_y_estado_ya_no_existe(): void
    {
        $this->assertNull($this->indexDefinition('items', 'items_category_id_status_index'));
        $this->assertNotNull($this->indexDefinition('items', 'items_live_category_id_status_index'));
    }
}
