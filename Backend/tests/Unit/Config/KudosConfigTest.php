<?php

namespace Tests\Unit\Config;

use Tests\TestCase;

class KudosConfigTest extends TestCase
{
    public function test_el_limite_auth_vale_6_si_la_variable_esta_vacia(): void
    {
        $this->assertSame(6, $this->loadWithEnv('KUDOS_AUTH_PER_MINUTE', '')['auth']['per_minute']);
    }

    public function test_el_limite_auth_se_lee_de_la_variable_de_entorno(): void
    {
        $this->assertSame(30, $this->loadWithEnv('KUDOS_AUTH_PER_MINUTE', '30')['auth']['per_minute']);
    }

    /**
     * Carga config/kudos.php con la variable fijada y deja $_ENV y $_SERVER como estaban.
     */
    private function loadWithEnv(string $name, string $value): array
    {
        $previous = [
            'env' => array_key_exists($name, $_ENV) ? $_ENV[$name] : null,
            'server' => array_key_exists($name, $_SERVER) ? $_SERVER[$name] : null,
        ];
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;

        try {
            return require config_path('kudos.php');
        } finally {
            foreach (['env' => '_ENV', 'server' => '_SERVER'] as $key => $global) {
                if ($previous[$key] === null) {
                    unset($GLOBALS[$global][$name]);
                } else {
                    $GLOBALS[$global][$name] = $previous[$key];
                }
            }
        }
    }
}
