<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Lectura de las variables de entorno en config/: una vacía o no válida deja el valor por defecto.
 */
class ConfigTest extends TestCase
{
    #[TestWith(['', 6])]
    #[TestWith(['seis', 6])]
    #[TestWith(['6x', 6])]
    #[TestWith(['0', 6])]
    #[TestWith(['-3', 6])]
    #[TestWith(['2.5', 6])]
    #[TestWith(['30', 30])]
    public function test_el_limite_auth_se_lee_de_la_variable_y_vale_6_si_no_es_valida(string $value, int $expected): void
    {
        $this->assertSame($expected, $this->loadConfig('kudos', ['KUDOS_AUTH_PER_MINUTE' => $value])['auth']['per_minute']);
    }

    #[TestWith(['', 20])]
    #[TestWith(['veinte', 20])]
    #[TestWith(['0', 20])]
    #[TestWith(['50', 50])]
    public function test_el_limite_de_cuentas_nuevas_se_lee_de_la_variable_y_vale_20_si_no_es_valida(string $value, int $expected): void
    {
        $this->assertSame($expected, $this->loadConfig('kudos', ['KUDOS_REGISTRATIONS_PER_DAY' => $value])['auth']['registrations_per_day']);
    }

    public function test_el_catalogo_usa_los_valores_por_defecto_si_las_variables_estan_vacias(): void
    {
        // Con env('X', 'defecto') el valor sería '' (la variable existe, aunque vacía); por eso se usa "?:".
        $config = $this->loadConfig('catalog', array_fill_keys(
            ['CATALOG_USER_AGENT', 'CATALOG_IMPORT_LIMIT', 'TMDB_API_TOKEN', 'IGDB_CLIENT_ID', 'IGDB_CLIENT_SECRET'],
            '',
        ));

        $this->assertSame('KudosBot/1.0 (+https://kudos.dcerdan.es)', $config['user_agent']);
        $this->assertSame(50, $config['import_limit']);
        $this->assertNull($config['providers']['tmdb']['token']);
        $this->assertNull($config['providers']['igdb']['client_id']);
        $this->assertNull($config['providers']['igdb']['client_secret']);
    }

    /**
     * Carga un archivo de config/ con las variables dadas y deja $_ENV y $_SERVER como estaban.
     *
     * @param  array<string, string>  $variables
     */
    private function loadConfig(string $file, array $variables): array
    {
        [$env, $server] = [$_ENV, $_SERVER];
        $_ENV = [...$_ENV, ...$variables];
        $_SERVER = [...$_SERVER, ...$variables];

        try {
            return require config_path("{$file}.php");
        } finally {
            [$_ENV, $_SERVER] = [$env, $server];
        }
    }
}
