<?php

namespace Tests\Unit\Catalog\Data;

use App\Catalog\Data\CatalogItemData;
use Error;
use ReflectionClass;
use Tests\TestCase;

class CatalogItemDataTest extends TestCase
{
    public function test_el_dto_es_inmutable(): void
    {
        $data = new CatalogItemData(
            provider: 'tmdb',
            externalId: 'movie:603',
            categorySlug: 'peliculas',
            name: 'Matrix',
            originalTitle: 'The Matrix',
            description: null,
            descriptionSource: null,
            descriptionUrl: null,
            releasedAt: '1999-03-31',
            attributes: [],
            popularity: 80.5,
            wikidataId: 'Q83495',
            sourceUrl: null,
            images: [],
        );

        $this->assertSame('Matrix', $data->name);
        $this->assertSame('movie:603', $data->externalId);

        $this->expectException(Error::class);
        $data->name = 'Otro';
    }

    public function test_with_description_devuelve_una_copia_con_otra_descripcion(): void
    {
        $data = new CatalogItemData(
            provider: 'tmdb',
            externalId: 'movie:603',
            categorySlug: 'peliculas',
            name: 'Matrix',
            originalTitle: 'The Matrix',
            description: null,
            descriptionSource: null,
            descriptionUrl: null,
            releasedAt: '1999-03-31',
            attributes: ['year' => 1999],
            popularity: 80.5,
            wikidataId: 'Q83495',
            sourceUrl: 'https://www.themoviedb.org/movie/603',
            images: [['url' => 'https://image.tmdb.org/t/p/w780/a.jpg', 'role' => 'poster', 'license' => null, 'author' => null, 'source_url' => null]],
        );

        $copy = $data->withDescription('Texto.', 'wikipedia_es', 'https://es.wikipedia.org/wiki/Matrix');

        $this->assertNull($data->description);
        $this->assertNull($data->descriptionSource);
        $this->assertSame('Texto.', $copy->description);
        $this->assertSame('wikipedia_es', $copy->descriptionSource);
        $this->assertSame('https://es.wikipedia.org/wiki/Matrix', $copy->descriptionUrl);
        $this->assertNotSame($data, $copy);

        foreach (['provider', 'externalId', 'categorySlug', 'name', 'originalTitle', 'releasedAt', 'attributes', 'popularity', 'wikidataId', 'sourceUrl', 'images'] as $field) {
            $this->assertSame($data->{$field}, $copy->{$field}, $field);
        }
    }

    public function test_los_campos_nuevos_tienen_valor_por_defecto_y_with_description_los_conserva(): void
    {
        $base = [
            'provider' => 'igdb',
            'externalId' => '113112',
            'categorySlug' => 'videojuegos',
            'name' => 'Hades',
            'originalTitle' => null,
            'description' => null,
            'descriptionSource' => null,
            'descriptionUrl' => null,
            'releasedAt' => '2020-09-17',
            'attributes' => [],
            'popularity' => 1.0,
            'wikidataId' => null,
            'sourceUrl' => null,
            'images' => [],
        ];

        $plain = new CatalogItemData(...$base);

        $this->assertSame([], $plain->secondarySources);
        $this->assertNull($plain->fallbackDescription);
        $this->assertNull($plain->fallbackDescriptionSource);
        $this->assertNull($plain->fallbackDescriptionUrl);

        $data = new CatalogItemData(...$base, secondarySources: [['provider' => 'steam', 'external_id' => '1145360', 'url' => 'https://store.steampowered.com/app/1145360/']],
            fallbackDescription: 'English text.', fallbackDescriptionSource: 'steam', fallbackDescriptionUrl: 'https://store.steampowered.com/app/1145360/?l=english');

        $copy = $data->withDescription('Texto.', 'wikipedia_es', 'https://es.wikipedia.org/wiki/Hades');

        $this->assertSame($data->secondarySources, $copy->secondarySources);
        $this->assertSame('English text.', $copy->fallbackDescription);
        $this->assertSame('steam', $copy->fallbackDescriptionSource);
        $this->assertSame('https://store.steampowered.com/app/1145360/?l=english', $copy->fallbackDescriptionUrl);
    }

    public function test_with_description_copia_todos_los_demas_campos(): void
    {
        // Un valor distinto del de por defecto para cada parámetro del constructor: si se añade un campo y
        // withDescription() no lo copia, la copia lo deja en su valor por defecto y el test falla.
        $arguments = [];

        foreach ((new ReflectionClass(CatalogItemData::class))->getConstructor()->getParameters() as $parameter) {
            $type = (string) $parameter->getType();

            $arguments[$parameter->getName()] = match (ltrim($type, '?')) {
                'array' => [['clave' => 'valor-'.$parameter->getName()]],
                'float' => 42.5,
                'int' => 42,
                'bool' => true,
                default => 'valor-'.$parameter->getName(),
            };
        }

        $data = new CatalogItemData(...$arguments);
        $copy = $data->withDescription('Otra.', 'wikipedia_es', 'https://es.wikipedia.org/wiki/Otra');

        $descriptionFields = ['description', 'descriptionSource', 'descriptionUrl'];
        $this->assertEquals(
            array_diff_key(get_object_vars($data), array_flip($descriptionFields)),
            array_diff_key(get_object_vars($copy), array_flip($descriptionFields)),
        );
        $this->assertSame('Otra.', $copy->description);
    }
}
