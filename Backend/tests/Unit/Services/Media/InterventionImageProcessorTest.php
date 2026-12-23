<?php

namespace Tests\Unit\Services\Media;

use App\Services\Media\InterventionImageProcessor;
use PHPUnit\Framework\TestCase;

/**
 * Metadatos de la conversión a WebP: las dimensiones son las de la original y el color dominante sale de la imagen ya
 * reducida, sin copiar la original.
 */
class InterventionImageProcessorTest extends TestCase
{
    private string $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = sys_get_temp_dir().'/kudos-img-'.uniqid('', true).'.png';
        $image = imagecreatetruecolor(600, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 60));
        imagepng($image, $this->source);
    }

    protected function tearDown(): void
    {
        @unlink($this->source);

        parent::tearDown();
    }

    public function test_reduce_la_imagen_y_guarda_las_dimensiones_originales_y_el_color(): void
    {
        $result = (new InterventionImageProcessor)->toWebp($this->source, ['banner' => 400, 'thumb' => 200]);

        $this->assertSame(
            ['width' => 600, 'height' => 300, 'orientation' => 'landscape', 'aspect_ratio' => 2.0],
            array_diff_key($result['meta'], ['color' => true]),
        );
        $this->assertColorClose($result['meta']['color']);
        $this->assertSame([400, 200], $this->webpSize($result['images']['banner']));
        $this->assertSame([200, 100], $this->webpSize($result['images']['thumb']));
    }

    public function test_recorta_a_cuadrado_y_mantiene_el_color(): void
    {
        $result = (new InterventionImageProcessor)->toWebp($this->source, ['avatar' => 64], square: true);

        $this->assertColorClose($result['meta']['color']);
        $this->assertSame([64, 64], $this->webpSize($result['images']['avatar']));
    }

    /** @return array{int, int} */
    private function webpSize(string $webp): array
    {
        [$width, $height, $type] = getimagesizefromstring($webp);
        $this->assertSame(IMAGETYPE_WEBP, $type);

        return [$width, $height];
    }

    /**
     * El color de la imagen de prueba (200, 30, 60), con un margen por canal: el redondeo al reducir cambia según la
     * libgd (la que trae PHP en Sail da c81e3c; la del sistema en el CI, c71e3c).
     */
    private function assertColorClose(string $hex): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{6}$/', $hex);

        foreach ([200, 30, 60] as $i => $expected) {
            $this->assertEqualsWithDelta($expected, hexdec(substr($hex, $i * 2, 2)), 2, "Canal {$i} del color {$hex}");
        }
    }
}
