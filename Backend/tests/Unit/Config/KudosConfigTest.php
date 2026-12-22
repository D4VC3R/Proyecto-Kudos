<?php

namespace Tests\Unit\Config;

use Tests\TestCase;

class KudosConfigTest extends TestCase
{
    public function test_el_limite_auth_vale_6_si_la_variable_esta_vacia(): void
    {
        $this->assertSame(6, $this->loadWithEnv('KUDOS_AUTH_PER_MINUTE', '')['auth']['per_minute']);
    }

    public function test_el_limite_auth_vale_6_si_la_variable_no_es_un_entero_positivo(): void
    {
        foreach (['seis', '6x', '0', '-3', '2.5'] as $value) {
            $this->assertSame(6, $this->loadWithEnv('KUDOS_AUTH_PER_MINUTE', $value)['auth']['per_minute'], $value);
        }
    }

    public function test_el_limite_auth_se_lee_de_la_variable_de_entorno(): void
    {
        $this->assertSame(30, $this->loadWithEnv('KUDOS_AUTH_PER_MINUTE', '30')['auth']['per_minute']);
    }

    public function test_el_limite_de_cuentas_nuevas_se_lee_de_la_variable_y_vale_20_si_no_es_valida(): void
    {
        foreach (['' => 20, 'veinte' => 20, '0' => 20, '50' => 50] as $value => $expected) {
            $this->assertSame($expected, $this->loadWithEnv('KUDOS_REGISTRATIONS_PER_DAY', (string) $value)['auth']['registrations_per_day'], (string) $value);
        }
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
