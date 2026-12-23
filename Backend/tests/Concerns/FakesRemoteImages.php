<?php

namespace Tests\Concerns;

use App\Contracts\Media\HostResolverInterface;
use Illuminate\Http\UploadedFile;

/**
 * Descargas de imágenes sin red (R4): resolución de host falseada y PNG reales generados con GD.
 */
trait FakesRemoteImages
{
    /**
     * Sustituye la resolución DNS de RemoteImageDownloader. Con null, el host "no resuelve" (devuelve el host).
     *
     * @param  array<string, string>  $ipsByHost  IP de los hosts que no resuelven a `$ip`.
     */
    protected function fakeHostResolver(?string $ip = '8.8.8.8', array $ipsByHost = []): void
    {
        $this->app->instance(HostResolverInterface::class, new class($ip, $ipsByHost) implements HostResolverInterface
        {
            public function __construct(private readonly ?string $ip, private readonly array $ipsByHost) {}

            public function resolve(string $host): string
            {
                return $this->ipsByHost[$host] ?? $this->ip ?? $host;
            }
        });
    }

    /** Contenido de un PNG válido para Http::fake(). */
    protected function fakePng(int $width = 40, int $height = 60): string
    {
        // Se guarda en una variable: el archivo temporal se borra cuando el UploadedFile se destruye.
        $file = UploadedFile::fake()->image('imagen.png', $width, $height);

        return (string) file_get_contents($file->getRealPath());
    }

    /**
     * PNG válido de un solo color con muchos píxeles y muy poco peso (1 bit por píxel, comprimido): el caso que agota
     * la memoria al decodificarlo. Se escribe a mano, fila a fila, porque GD necesitaría esa memoria para crearlo.
     */
    protected function fakeFlatPng(int $width, int $height): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        // Cabecera: ancho, alto, profundidad 1, escala de grises, compresión, filtro y entrelazado por defecto.
        $header = pack('NNCCCCC', $width, $height, 1, 0, 0, 0, 0);

        $row = "\0".str_repeat("\0", intdiv($width + 7, 8));
        $deflate = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $data = '';
        for ($y = 0; $y < $height; $y++) {
            $data .= deflate_add($deflate, $row, ZLIB_NO_FLUSH);
        }
        $data .= deflate_add($deflate, '', ZLIB_FINISH);

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', $header).$chunk('IDAT', $data).$chunk('IEND', '');
    }
}
