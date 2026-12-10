<?php

namespace Tests\Unit\Catalog;

use Tests\TestCase;

/**
 * Los parámetros de descubrimiento viven en config/discovery.php, no en config/catalog.php.
 */
class DiscoveryConfigTest extends TestCase
{
    public function test_las_claves_de_descubrimiento_estan_en_discovery_y_no_en_catalog(): void
    {
        foreach (['queue_weights', 'queue_candidates', 'queue_recency', 'onboarding_items', 'similar', 'recommendations', 'home'] as $key) {
            $this->assertNotNull(config("discovery.{$key}"), "Falta discovery.{$key}");
            $this->assertNull(config("catalog.{$key}"), "catalog.{$key} debería haberse movido");
        }

        $this->assertEqualsWithDelta(1.0, array_sum(config('discovery.queue_weights')), 0.0001);
    }
}
