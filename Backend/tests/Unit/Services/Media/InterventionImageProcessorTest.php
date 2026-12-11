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

    private ?string $target = null;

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
        if ($this->target !== null) {
            @unlink($this->target);
        }

        parent::tearDown();
    }

    public function test_reduce_la_imagen_y_guarda_las_dimensiones_originales_y_el_color(): void
    {
        $result = (new InterventionImageProcessor)->convertToWebp($this->source, 80, 200);
        $this->target = $result['path'];

        $this->assertSame([
            'width' => 600,
            'height' => 300,
            'orientation' => 'landscape',
            'aspect_ratio' => 2.0,
            'color' => 'c81e3c',
        ], $result['meta']);
        $this->assertSame([200, 100], array_slice(getimagesize($this->target), 0, 2));
    }

    public function test_recorta_a_cuadrado_y_mantiene_el_color(): void
    {
        $result = (new InterventionImageProcessor)->convertToWebp($this->source, 80, 64, null, true);
        $this->target = $result['path'];

        $this->assertSame('c81e3c', $result['meta']['color']);
        $this->assertSame([64, 64], array_slice(getimagesize($this->target), 0, 2));
    }

    public function test_extract_meta_devuelve_dimensiones_y_color(): void
    {
        $meta = (new InterventionImageProcessor)->extractMeta($this->source);

        $this->assertSame(600, $meta['width']);
        $this->assertSame('c81e3c', $meta['color']);
    }
}
