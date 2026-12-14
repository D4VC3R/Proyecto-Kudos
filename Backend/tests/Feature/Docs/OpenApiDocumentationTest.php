<?php

namespace Tests\Feature\Docs;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenApiDocumentationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Generar la especificación recorre las 90 rutas: se hace una vez para toda la clase.
     */
    private static ?array $spec = null;

    private function spec(): array
    {
        return self::$spec ??= app(Generator::class)(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));
    }

    private function jsonSchema(string $path, string $method, int $status): array
    {
        return $this->spec()['paths'][$path][$method]['responses'][$status]['content']['application/json']['schema'];
    }

    public function test_la_documentacion_no_es_publica_fuera_de_local(): void
    {
        $this->get('/docs/api')->assertForbidden();
        $this->get('/docs/api.json')->assertForbidden();
    }

    public function test_la_configuracion_carga_sin_el_paquete_instalado(): void
    {
        // En producción no está dedoc/scramble: ::class no carga la clase, pero una constante o un
        // enum del paquete en config/scramble.php rompería el arranque de la aplicación.
        $config = file_get_contents(config_path('scramble.php'));

        $this->assertSame(0, preg_match('/::(?!class\b)/', $config));
    }

    public function test_un_listado_documenta_el_sobre_de_respond_list(): void
    {
        $schema = $this->jsonSchema('/items', 'get', 200);

        $this->assertSame(['data', 'meta', 'links'], $schema['required']);
        $this->assertSame('#/components/schemas/ItemListResource', $schema['properties']['data']['items']['$ref']);
        $this->assertSame(['current_page', 'per_page', 'has_more'], $schema['properties']['meta']['required']);
    }

    public function test_una_ficha_sin_meta_no_documenta_la_clave_meta(): void
    {
        $schema = $this->jsonSchema('/profile', 'get', 200);

        $this->assertSame(['data'], $schema['required']);
        $this->assertArrayNotHasKey('meta', $schema['properties']);
        $this->assertSame('#/components/schemas/ProfileResource', $schema['properties']['data']['$ref']);
    }

    public function test_una_mutacion_con_estado_condicional_documenta_cada_codigo(): void
    {
        foreach ([200, 201] as $status) {
            $schema = $this->jsonSchema('/votes', 'post', $status);

            $this->assertSame(['message', 'data', 'meta'], $schema['required']);
            $this->assertSame('#/components/schemas/VoteResource', $schema['properties']['data']['$ref']);
        }
    }

    public function test_los_errores_siguen_el_formato_de_kudos(): void
    {
        $responses = $this->spec()['components']['responses'];

        $validation = $responses['ValidationException']['content']['application/json']['schema'];
        $error = $validation['properties']['error'];
        $this->assertSame(['error'], $validation['required']);
        $this->assertSame(['validation_error'], $error['properties']['code']['enum']);
        $this->assertSame(['code', 'message', 'details'], $error['required']);

        $unauthenticated = $responses['AuthenticationException']['content']['application/json']['schema']['properties']['error'];
        $this->assertSame(['unauthenticated'], $unauthenticated['properties']['code']['enum']);
        $this->assertArrayNotHasKey('details', $unauthenticated['properties']);
    }

    public function test_respond_error_sin_details_no_documenta_la_clave(): void
    {
        $error = $this->jsonSchema('/login', 'post', 401)['properties']['error'];

        $this->assertSame(['code', 'message'], $error['required']);
        $this->assertArrayNotHasKey('details', $error['properties']);
    }

    public function test_respond_error_con_details_vacio_no_documenta_la_clave(): void
    {
        $error = $this->jsonSchema('/verify-email/{id}/{hash}', 'get', 403)['properties']['error'];

        $this->assertSame(['code', 'message'], $error['required']);
        $this->assertArrayNotHasKey('details', $error['properties']);
    }

    public function test_las_rutas_autenticadas_piden_el_token_bearer(): void
    {
        $spec = $this->spec();

        $this->assertSame('bearer', $spec['components']['securitySchemes']['http']['scheme']);
        $this->assertSame([], $spec['paths']['/items']['get']['security']);
        $this->assertArrayNotHasKey('security', $spec['paths']['/profile']['get']);
    }
}
