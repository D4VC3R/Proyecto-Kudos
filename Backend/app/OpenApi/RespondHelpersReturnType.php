<?php

namespace App\OpenApi;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\ArrayType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\Union;
use Illuminate\Http\JsonResponse;

/**
 * Le dice a Scramble qué devuelven los respond* del controlador base.
 *
 * Por sí solo, Scramble lee el cuerpo de esos métodos sin tener en cuenta los if: documenta como
 * obligatorias las claves que solo se añaden a veces (meta, links, details) y, cuando la llamada
 * no pasa meta, no sabe resolver el [] por defecto y lo publica como un string. Aquí el sobre se
 * construye con los argumentos de cada llamada: una clave opcional solo aparece si se pasa.
 *
 * Solo se carga desde config/scramble.php: Scramble es una dependencia de desarrollo.
 */
class RespondHelpersReturnType implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(Controller::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        return match ($event->name) {
            'respondData' => $this->json([
                'data' => $event->getArg('data', 0),
                'meta' => $this->passed($event, 'meta', 1),
            ], $event->getArg('status', 2, new LiteralIntegerType(200))),
            'respondMutation' => $this->json([
                'message' => $event->getArg('message', 0, new StringType),
                'data' => $this->passed($event, 'data', 1),
                'meta' => $this->passed($event, 'meta', 2),
            ], $event->getArg('status', 3, new LiteralIntegerType(200))),
            'respondList' => $this->json([
                'data' => $event->getArg('data', 0),
                'meta' => $this->passed($event, 'meta', 1),
                'links' => $this->passed($event, 'links', 2),
            ], $event->getArg('status', 3, new LiteralIntegerType(200))),
            'respondError' => $this->json([
                'error' => $this->keyedArray([
                    'code' => $event->getArg('code', 0, new StringType),
                    'message' => $event->getArg('message', 1, new StringType),
                    'details' => $this->passed($event, 'details', 2),
                ]),
            ], $event->getArg('status', 3, new LiteralIntegerType(400))),
            default => null,
        };
    }

    /**
     * El tipo del argumento si la llamada lo pasa con un valor; null si no (y la clave no se documenta).
     * Un [] literal cuenta como no pasado: los helpers también quitan la clave cuando el valor es vacío.
     */
    private function passed(MethodCallEvent $event, string $name, int $position): ?Type
    {
        $type = $event->arguments->get($name, $position, null);

        if ($type instanceof NullType || ($type instanceof KeyedArrayType && $type->items === [])) {
            return null;
        }

        return $type;
    }

    /**
     * Con un estado que depende de una condición (status: $wasExisting ? 200 : 201) se documenta una
     * respuesta por cada código posible; Scramble no sabe leer un JsonResponse con varios estados.
     *
     * @param  array<string, Type|null>  $items
     */
    private function json(array $items, Type $status): Type
    {
        $payload = $this->keyedArray($items);
        $statuses = $status instanceof Union ? $status->types : [$status];

        return Union::wrap(array_map(
            fn (Type $code) => new Generic(JsonResponse::class, [$payload, $code, new ArrayType]),
            $statuses,
        ));
    }

    /**
     * @param  array<string, Type|null>  $items
     */
    private function keyedArray(array $items): KeyedArrayType
    {
        $present = array_filter($items, fn (?Type $type) => $type !== null);

        return new KeyedArrayType(array_map(
            fn (string $key, Type $type) => new ArrayItemType_($key, $type),
            array_keys($present),
            array_values($present),
        ));
    }
}
