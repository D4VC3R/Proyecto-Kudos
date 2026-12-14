<?php

namespace App\OpenApi;

use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\ExceptionToResponseExtensions\AuthenticationExceptionToResponseExtension;
use Dedoc\Scramble\Support\ExceptionToResponseExtensions\AuthorizationExceptionToResponseExtension;
use Dedoc\Scramble\Support\ExceptionToResponseExtensions\HttpExceptionToResponseExtension;
use Dedoc\Scramble\Support\ExceptionToResponseExtensions\NotFoundExceptionToResponseExtension;
use Dedoc\Scramble\Support\ExceptionToResponseExtensions\ValidationExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types as OpenApiTypes;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Validation\ValidationException;

/**
 * Documenta las excepciones con el formato de error de Kudos: {"error": {"code", "message", "details?"}}.
 *
 * Scramble trae el formato de Laravel ({"message", "errors"}), pero bootstrap/app.php lo reescribe
 * para toda la API. Se reutilizan las extensiones del paquete para saber qué excepción da qué código
 * HTTP y solo se cambia el cuerpo; al registrarse después, Scramble usa esta en su lugar.
 */
class KudosErrorResponses extends ExceptionToResponseExtension
{
    /**
     * Los códigos de error de bootstrap/app.php por código HTTP.
     */
    private const CODES = [
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        422 => 'validation_error',
        429 => 'too_many_requests',
    ];

    private const DEFAULTS = [
        ValidationExceptionToResponseExtension::class,
        AuthorizationExceptionToResponseExtension::class,
        AuthenticationExceptionToResponseExtension::class,
        HttpExceptionToResponseExtension::class,
        NotFoundExceptionToResponseExtension::class,
    ];

    public function shouldHandle(Type $type)
    {
        return $this->defaultFor($type) !== null;
    }

    public function toResponse(Type $type)
    {
        $response = $this->defaultFor($type)?->toResponse($type);

        if (! $response instanceof Response) {
            return $response;
        }

        $error = (new OpenApiTypes\ObjectType)
            ->addProperty('code', $this->code((int) $response->code))
            ->addProperty('message', (new OpenApiTypes\StringType)->setDescription('Mensaje para mostrar al usuario.'))
            ->setRequired(['code', 'message']);

        if ($type instanceof ObjectType && $type->isInstanceOf(ValidationException::class)) {
            $error
                ->addProperty('details', (new OpenApiTypes\ObjectType)
                    ->setDescription('Los mensajes de cada campo que no ha pasado la validación.')
                    ->additionalProperties((new OpenApiTypes\ArrayType)->setItems(new OpenApiTypes\StringType)))
                ->addRequired(['details']);
        }

        return $response->setContent('application/json', Schema::fromType(
            (new OpenApiTypes\ObjectType)->addProperty('error', $error)->setRequired(['error']),
        ));
    }

    public function reference(ObjectType $type)
    {
        $default = $this->defaultFor($type);

        return $default !== null && method_exists($default, 'reference') ? $default->reference($type) : null;
    }

    /**
     * La última extensión del paquete que entiende la excepción, como hace el propio Scramble.
     */
    private function defaultFor(Type $type): ?ExceptionToResponseExtension
    {
        foreach (array_reverse(self::DEFAULTS) as $class) {
            $extension = new $class($this->infer, $this->openApiTransformer, $this->components);

            if ($extension->shouldHandle($type)) {
                return $extension;
            }
        }

        return null;
    }

    private function code(int $status): OpenApiTypes\StringType
    {
        $type = new OpenApiTypes\StringType;

        return isset(self::CODES[$status]) ? $type->enum([self::CODES[$status]]) : $type;
    }
}
